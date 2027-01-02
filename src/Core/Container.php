<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\BindingRegistry;
use KaririCode\DependencyInjection\Core\Binding\ConcreteKind;
use KaririCode\DependencyInjection\Core\Binding\ContextualBindingBuilder;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Compiler\CompilationSource;
use KaririCode\DependencyInjection\Core\Compiler\CompiledBindings;
use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\CompiledTables;
use KaririCode\DependencyInjection\Core\Compiler\ResolutionContext;
use KaririCode\DependencyInjection\Core\Compiler\ResolutionStack;
use KaririCode\DependencyInjection\Core\Resolution\AutoWiringResolver;
use KaririCode\DependencyInjection\Core\Resolution\InstanceBuilder;
use KaririCode\DependencyInjection\Core\Scope\ScopeRegistry;
use KaririCode\DependencyInjection\Event\ResolutionFailed;
use KaririCode\DependencyInjection\Event\ServiceResolved;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\CaptiveDependencyException;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
use KaririCode\DependencyInjection\Exception\DiCode;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Provider\DeferredProvider;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The application's dependency injection container: kariricode/contract's
 * BindableContainer for providers and PSR-11 for everyone else.
 *
 * get() tries, in order: cached singleton → instance() value → deferred
 * provider → compiled definition → binding → auto-wiring. The last two run
 * with the id marked, so a cycle through classes, factories or aliases raises
 * CircularDependencyException instead of exhausting the stack; compiled
 * definitions have no cycle of their own. NotFoundException is thrown only for the requested id; a missing
 * dependency is ContainerException 3115.
 *
 * Preconditions: bind while providers register and resolve from boot() on.
 * bind() refuses an id that is already bound (3100); replace() overrides it
 * explicitly. freeze() seals bindings, contextual bindings and decorators;
 * instance() stays writable because it holds runtime values.
 *
 * Thread-safety: Fibers may share a container (ADR-013). A cycle is judged
 * by the call stack that asks, the first shared service built is the one
 * every Fiber gets, and a scope belongs to the Fiber that began it. A Swoole
 * coroutine is not a Fiber: build the shared services before sharing the
 * container. Bind while the application boots, before it serves.
 *
 * Side effects: bind(), instance() and the other registration methods change
 * configuration; get() may build services, cache singletons and scoped
 * instances, load a deferred provider, and dispatch ServiceResolved or
 * ResolutionFailed through the PSR-14 dispatcher when one is given.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 *
 * interface Mailer {}
 * final class SmtpMailer implements Mailer
 * {
 *     public function __construct(public string $dsn = 'smtp://localhost') {}
 * }
 * final class SignupService
 * {
 *     public function __construct(public Mailer $mailer) {}
 * }
 *
 * $container = new Container();
 * $container->singleton(Mailer::class, SmtpMailer::class);
 *
 * $signup = $container->get(SignupService::class);   // auto-wired
 *
 * assert($signup->mailer === $container->get(Mailer::class));
 * ```
 *
 * References: ARFA 1.3 P1 (immutable bindings, freeze), P4 (PSR-11 and the
 * contract, no protocol types), P5 (PSR-14 events, ADR-006); Spec V4.3.3
 * §8.4, §9.3, §12, §31; PHP-FIG PSR-11; ADR-004, ADR-005.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @since 4.0.0
 *
 * @api
 */
final class Container implements BindableContainer, ContainerInterface
{
    /**
     * The ids under which the container gives itself.
     *
     * @internal
     */
    public const array SELF = [self::class => true, ContainerInterface::class => true, BindableContainer::class => true];

    public readonly BindingRegistry $bindings;

    public readonly ScopeRegistry $scopes;

    /** @var array<string, mixed> shared instances built by the container */
    public private(set) array $singletons = [];

    /** Created when something is built by reflection or decorated, which a compiled container seldom does (ADR-015). */
    private ?InstanceBuilder $builder = null;
    private ?CompiledDefinitions $compiled = null;

    /** How compiled services build each other; null once the container must take part in every build. */
    private ?ResolutionContext $direct = null;
    private ?ResolutionContext $asking = null;
    private ?ResolutionStack $stack = null;

    /** @var array<string, mixed> values registered with instance(), null included */
    private array $instances = [];

    /** @var list<ServiceProvider> */
    private array $providers = [];

    /** @var array<string, DeferredProvider> service id → provider not registered yet */
    private array $deferred = [];

    /** The compiled service that was asked for first, while its graph is built directly. */
    private ?string $entered = null;

    /** Whether what is built directly has its marks in $resolving, because one of those services is asking. */
    private bool $marked = false;

    /** @var array<string, true> ids under resolution, in entry order */
    private array $resolving = [];

    /** How many services that will be kept are under construction: shared ones, and lazy ones that a shared one holds. */
    private int $keeping = 0;

    /** @var array<string, bool> */
    private array $autowirable = [];

    /** @var array<string, true> ids that a value or a binding given at run time took from the compiled definitions */
    private array $replaced = [];

    /** True while the compiled definitions register again the decorators that were validated when compiling. */
    private bool $restoring = false;

    private bool $booted = false;

    public function __construct(
        private readonly ?EventDispatcherInterface $events = null,
    ) {
        $this->bindings = new BindingRegistry();
        $this->scopes = new ScopeRegistry();
    }

    /** Container backed by definitions generated with ContainerCompiler. */
    public static function fromCompiled(CompiledDefinitions $compiled, ?EventDispatcherInterface $events = null): self
    {
        $container = new self($events);
        $container->compiled = $compiled;

        if ($compiled instanceof CompiledTables) {
            $container->restore($compiled);
        } else {
            $container->restoring = true;
            $compiled->configure($container);
            $container->restoring = false;
        }

        if ($compiled instanceof CompiledBindings && ! $events instanceof EventDispatcherInterface) {
            $container->direct = ResolutionContext::direct(container: $container, builder: $container->builder, shared: $container->singletons);
        }

        return $container;
    }

    // ── PSR-11 ───────────────────────────────────────────────────────────

    /**
     * @throws NotFoundException            when $id is unknown
     * @throws DependencyInjectionException when building the entry fails
     */
    #[\Override]
    public function get(string $id): mixed
    {
        if (isset($this->singletons[$id])) {
            return $this->singletons[$id];
        }

        try {
            // Compiled services have no cycle between them (ADR-012), so they are built without a mark. A constructor
            // that holds the container can close one: what it asks for is resolved from within.
            if (null !== $this->direct && null === $this->entered && $this->compiled?->has($id) && ! \Fiber::getCurrent() instanceof \Fiber) {
                $this->entered = $id;

                try {
                    return $this->compiled->resolve($id, $this->direct);
                } finally {
                    $this->entered = null;
                }
            }

            if (null === $this->entered) {
                return $this->resolve($id);
            }

            return $this->resolveFromWithin($id);
        } catch (\Throwable $exception) {
            $this->fail($id, $exception);
        }
    }

    #[\Override]
    public function has(string $id): bool
    {
        return isset($this->singletons[$id])
            || \array_key_exists($id, $this->instances)
            || isset(self::SELF[$id])
            || $this->bindings->has($id)
            || ($this->compiled instanceof CompiledDefinitions && $this->compiled->has($id))
            || isset($this->deferred[$id])
            || $this->isAutowirable($id);
    }

    // ── Registration (kariricode/contract BindableContainer) ─────────────

    /**
     * Binds $abstract to a factory (receives the container), a class name,
     * another identifier (alias) or null (build $abstract itself).
     * 'Class::method' strings, arrays and invokable objects are factories;
     * wrap a plain function name as my_factory(...) to use it as one.
     *
     * @param callable|string|null $concrete
     */
    #[\Override]
    public function bind(string $abstract, callable|string|null $concrete = null, bool $singleton = false): void
    {
        $scope = $singleton ? Scope::Singleton : Scope::Transient;

        $this->register(null === $concrete
            ? $this->selfBinding($abstract, $scope)
            : new Binding(id: $abstract, concrete: $this->concreteFor($abstract, $concrete), scope: $scope));
    }

    /** Pre-built value of any type, null included; wins over bindings and compiled definitions. */
    #[\Override]
    public function instance(string $abstract, mixed $value): void
    {
        $this->forget($abstract);
        $this->instances[$abstract] = $value;
        if (null !== $this->compiled) {
            $this->replaceCompiled($abstract);
        }
    }

    /**
     * Shorthand for bind($abstract, $concrete, singleton: true).
     *
     * @param callable|string|null $concrete
     */
    public function singleton(string $abstract, callable|string|null $concrete = null): void
    {
        $this->bind(abstract: $abstract, concrete: $concrete, singleton: true);
    }

    /**
     * One shared instance per active named scope. A service that is shared by
     * all of them is refused it (3122): it would keep the one of the first.
     *
     * @param callable|string|null $concrete
     */
    public function scoped(string $abstract, callable|string|null $concrete = null, string $scope = 'request'): void
    {
        $this->register(null === $concrete
            ? $this->selfBinding(abstract: $abstract, scope: Scope::Scoped, scopeName: $scope)
            : new Binding(id: $abstract, concrete: $this->concreteFor($abstract, $concrete), scope: Scope::Scoped, scopeName: $scope));
    }

    /**
     * Class binding materialised as a PHP 8.4 lazy ghost: construction and
     * dependency resolution wait for the first property access.
     */
    public function lazy(
        string $abstract,
        ?string $class = null,
        Scope $scope = Scope::Singleton,
        string $scopeName = 'request',
    ): void {
        $target = $class ?? $abstract;
        $reflector = class_exists($target) ? new \ReflectionClass($target) : null;

        if (! $reflector instanceof \ReflectionClass || ! $reflector->isInstantiable() || $reflector->isInternal()) {
            throw BindingException::lazyNeedsUserClass($abstract);
        }

        $this->register(new Binding(id: $abstract, concrete: $target, scope: $scope, scopeName: Scope::Scoped === $scope ? $scopeName : null, lazy: true));
    }

    /** Registers a fully specified binding. Duplicate ids throw 3100; use replace(). */
    public function register(Binding $binding): void
    {
        $this->bindings->set($binding);
        $this->rebindCompiled($binding);
    }

    /**
     * Explicit override: swaps the concrete of $abstract, keeping scope,
     * scope name, tags and (for class names) laziness; drops cached instances.
     *
     * @param callable|string $concrete
     */
    public function replace(string $abstract, callable|string $concrete): void
    {
        $existing = $this->bindings->find($abstract) ?? $this->compiledBinding($abstract);
        $normalised = $this->concreteFor($abstract, $concrete);
        $binding = $existing instanceof Binding ? $existing->withConcrete($normalised) : new Binding($abstract, $normalised);

        $this->bindings->replace($binding);
        $this->forget($abstract);
        $this->rebindCompiled($binding);
    }

    public function when(string $consumer): ContextualBindingBuilder
    {
        return new ContextualBindingBuilder($this->builder()->contextual())->when($consumer);
    }

    /** Adds tags to a bound service; existing tags are kept. */
    public function tag(string $id, string ...$tags): void
    {
        $binding = $this->bindings->find($id) ?? $this->compiledBinding($id) ?? throw BindingException::tagWithoutBinding($id);

        $this->bindings->replace($binding->withTags(...$binding->tags, ...array_values($tags)));
    }

    /** Wraps $serviceId with $decoratorClass (higher priority = outer). */
    public function decorate(string $serviceId, string $decoratorClass, int $priority = 0): void
    {
        $decorators = $this->builder()->decorators();

        if ($this->restoring) {
            $decorators->restore(serviceId: $serviceId, decoratorClass: $decoratorClass, priority: $priority);

            return;
        }

        $decorators->register(serviceId: $serviceId, decoratorClass: $decoratorClass, priority: $priority);
        $this->takePart();
    }

    // ── Scopes ───────────────────────────────────────────────────────────

    public function beginScope(string $scope): void
    {
        $this->scopes->begin($scope);
    }

    public function endScope(string $scope): void
    {
        $this->scopes->end($scope);
    }

    // ── Providers ────────────────────────────────────────────────────────

    /**
     * Eager providers register at once (and boot at once if the container is
     * already booted). A DeferredProvider with identifiers in provides()
     * registers and boots when one of them is first requested.
     */
    public function addProvider(ServiceProvider $provider): void
    {
        $this->providers[] = $provider;

        if ($this->isDeferred($provider)) {
            foreach ($provider->provides() as $id) {
                $this->deferred[$id] = $provider;

                if ($this->compiles($id)) {
                    $this->takePart();
                }
            }

            return;
        }

        $provider->register($this);

        if ($this->booted) {
            $provider->boot();
        }
    }

    /** Boots eager providers once, in registration order. */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->booted = true;

        foreach ($this->providers as $provider) {
            if (! $this->isDeferred($provider)) {
                $provider->boot();
            }
        }
    }

    // ── Resolution helpers ───────────────────────────────────────────────

    /**
     * Builds a NEW instance with named constructor overrides, bypassing
     * caches. Aliases are followed and decorators applied, whether the
     * binding was compiled or not.
     *
     * @param array<string, mixed> $parameters
     *
     * @throws BindingException             when $id stands for a factory or a value, which take no overrides (3101)
     * @throws NotFoundException            when $id leads to no class that can be built
     * @throws DependencyInjectionException when a dependency cannot be built
     */
    public function make(string $id, array $parameters = []): mixed
    {
        return $this->decorated($id, $this->builder()->build(class: $this->classFor($id), container: $this, overrides: $parameters));
    }

    /**
     * Invokes a callable with auto-wired arguments (constructor rules apply,
     * including #[Inject]; contextual bindings use the closure scope class).
     *
     * @param callable $callable
     * @param array<string, mixed>     $parameters Named overrides.
     */
    public function call(callable $callable, array $parameters = []): mixed
    {
        $function = new \ReflectionFunction($callable(...));
        $consumer = $function->getClosureScopeClass()?->getName() ?? \Closure::class;

        return $callable(...$this->builder()->resolver()->resolveArguments(
            plan: AutoWiringResolver::planOf($function),
            consumer: $consumer,
            container: $this,
            overrides: $parameters,
        ));
    }

    /** @return list<mixed> Services carrying $tag, in registration order. */
    public function tagged(string $tag): array
    {
        $ids = $this->bindings->tagged($tag);

        if ($this->compiled instanceof CompiledDefinitions) {
            $ids = array_values(array_unique([...$this->compiled->tagged($tag), ...$ids]));
        }

        return array_map($this->get(...), $ids);
    }

    // ── Compilation ──────────────────────────────────────────────────────

    /**
     * Freezes bindings, contextual bindings and decorators (further writes
     * throw BindingException 3102) and returns them for ContainerCompiler.
     */
    public function freeze(): CompilationSource
    {
        $contextual = $this->builder()->contextual();
        $decorators = $this->builder()->decorators();
        $this->bindings->freeze();
        $contextual->freeze();
        $decorators->freeze();

        return new CompilationSource(
            bindings: $this->bindings,
            contextual: $contextual,
            decorators: $decorators,
            provided: array_map(\strval(...), array_keys(self::SELF + $this->instances + $this->deferred)),
        );
    }

    /**
     * Runtime-only ids declared by the compiled definitions that are still
     * unbound. Non-empty means the fromCompiled() setup is incomplete.
     *
     * @return list<string>
     */
    public function missingRuntimeBindings(): array
    {
        if (! $this->compiled instanceof CompiledDefinitions) {
            return [];
        }

        return array_values(array_filter(
            $this->compiled->runtimeBindings(),
            fn(string $id): bool => ! $this->bindings->has($id) && ! \array_key_exists($id, $this->instances),
        ));
    }

    // ── Resolution engine ────────────────────────────────────────────────

    /**
     * The service is built when it is first used. What it needs then goes to
     * the shared service that holds it, if one does.
     *
     * @internal Called by this class and by ResolutionContext.
     *
     * @param class-string $class
     */
    public function buildLater(string $class): object
    {
        $holders = $this->fromShared($this->linked());
        $arguments = [] === $holders ? null : fn(): array => $this->argumentsOf($holders, $class);

        return $this->builder()->lazy(class: $class, container: $this, arguments: $arguments);
    }

    /**
     * What ends with its scope is not given to a shared service, which would
     * go on with it. What a factory or a constructor asks for by itself is
     * theirs to keep or to let go.
     *
     * @internal Called by this class and by ResolutionContext before they give a scoped service.
     *
     * @throws CaptiveDependencyException when a shared service is waiting for it
     */
    public function refuseCaptive(string $id, string $scope): void
    {
        $building = $this->linked();

        if ([] === $building) {
            return;
        }

        $holders = $this->fromShared(array_values(array_diff($building, [$id])));

        if ([] !== $holders) {
            throw CaptiveDependencyException::heldByShared([...$holders, $id], $scope);
        }
    }

    private function resolve(string $id): mixed
    {
        // An instance comes before the provider. To ask for $id again after this would leave it twice on the stack, as a cycle does.
        while (isset($this->deferred[$id]) && ! \array_key_exists($id, $this->instances)) {
            $this->registerDeferred($this->deferred[$id]);
        }

        // A shared factory may give null, which isset() does not tell from a service that was not built.
        if (\array_key_exists($id, $this->singletons)) {
            return $this->singletons[$id];
        }

        if (\array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (isset(self::SELF[$id])) {
            return $this;
        }

        if (isset($this->resolving[$id])) {
            $this->refuseCycle();
        }

        $this->resolving[$id] = true;
        $started = null === $this->events ? 0 : hrtime(true);

        try {
            $value = $this->resolveEntry($id);
        } finally {
            unset($this->resolving[$id]);
        }

        $this->events?->dispatch(new ServiceResolved($id, (int) (hrtime(true) - $started)));

        return $value;
    }

    /**
     * A constructor or a factory asks for $id while compiled services build
     * each other. Until it has the answer, those services are marked and
     * what is built for it asks the container at every step, so that a cycle
     * is refused where it closes, as when nothing is compiled.
     */
    private function resolveFromWithin(string $id): mixed
    {
        // Only a compiled service can be under construction without a mark, and a Fiber has a stack of its own. When it
        // is a factory that asks, the compiler has told what would close a cycle.
        $direct = $this->direct;

        if ($this->marked || ! $this->compiles($id) || ($direct instanceof ResolutionContext && ! $direct->mayNeed($id)) || \Fiber::getCurrent() instanceof \Fiber) {
            return $this->resolve($id);
        }

        $stack = $this->stack();
        $building = $stack->building(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT));
        $askers = $direct instanceof ResolutionContext ? $stack->apart($id, $building) : null;

        if (null !== $direct && null !== $askers) {
            return $direct->under(askers: $askers, needs: null, build: fn(): mixed => $this->resolve($id));
        }

        $marks = array_diff_key(array_fill_keys($building, true), $this->resolving);
        $this->resolving += $marks;
        $this->marked = true;

        try {
            return $this->resolve($id);
        } finally {
            $this->marked = false;
            $this->resolving = array_diff_key($this->resolving, $marks);
        }
    }

    /** Throws the exception itself when it says what failed, or one that names the service that did. */
    private function fail(string $id, \Throwable $exception): never
    {
        $failure = match (true) {
            $exception instanceof NotFoundException && $exception->serviceId !== $id => ContainerException::dependencyNotFound($this->stack()->failed($exception) ?? $id, $exception),
            $exception instanceof DependencyInjectionException => $exception,
            default => ContainerException::resolutionFailed($this->stack()->failed($exception) ?? $id, $exception),
        };

        if ($this->events instanceof EventDispatcherInterface && [] === $this->stack()->building(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT))) {
            $this->events->dispatch(new ResolutionFailed(id: $id, code: $failure->getCode(), exception: $failure::class));
        }

        throw $failure;
    }

    /** From here on compiled services ask the container for each other, those under construction included. */
    private function takePart(): void
    {
        if (! $this->direct instanceof ResolutionContext) {
            return;
        }

        // The array moves to another reference: the methods under way hold the old one, where the context puts what
        // asks. A Fiber may have built something with the asking context, which has to follow the array.
        $singletons = $this->singletons;
        $this->singletons = &$singletons;
        $this->asking?->follow($this->singletons);
        $this->direct->ask($this->singletons, $this->replaced);
        $this->direct = null;
    }

    private function compiles(string $id): bool
    {
        return $this->compiled?->has($id) || ($this->compiled instanceof CompiledBindings && $this->compiled->autowires($id));
    }

    /** What the container has at run time comes before a compiled definition, so compiled services must ask. */
    private function replaceCompiled(string $id): void
    {
        if ($this->compiles($id)) {
            $this->replaced[$id] = true;
            $this->takePart();
        }
    }

    /** What was built for $id is dropped; what is being built for it will not be kept. */
    private function forget(string $id): void
    {
        unset($this->singletons[$id]);
        $this->scopes->forget($id);
    }

    /**
     * A binding registered at run time takes the place of the compiled one,
     * unless it says the same, as that of a provider that registers on every
     * boot does.
     */
    private function rebindCompiled(Binding $binding): void
    {
        if (! $this->compiled instanceof CompiledDefinitions) {
            return;
        }

        if (true !== $this->compiledBinding($binding->id)?->equals($binding)) {
            $this->forget($binding->id);
            $this->replaceCompiled($binding->id);
        } elseif (! \array_key_exists($binding->id, $this->instances)) {
            unset($this->replaced[$binding->id]);
        }
    }

    /**
     * has() is asked first because binding() has a branch for each compiled
     * service, and PHP prepares all of them when a request first calls it.
     */
    private function compiledBinding(string $id): ?Binding
    {
        return $this->compiled instanceof CompiledBindings && $this->compiled->has($id) ? $this->compiled->binding($id) : null;
    }

    /**
     * An id under resolution is a cycle when this call stack is the one
     * resolving it. Another Fiber has a stack of its own (ADR-013).
     */
    private function refuseCycle(): void
    {
        $chain = $this->stack()->cycle(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT));

        if (null !== $chain) {
            throw CircularDependencyException::detected($chain);
        }
    }

    private function stack(): ResolutionStack
    {
        return $this->stack ??= new ResolutionStack(\WeakReference::create($this), $this->compiled);
    }

    private function resolveEntry(string $id): mixed
    {
        if ($this->compiled instanceof CompiledDefinitions && ! isset($this->replaced[$id]) && $this->compiled->has($id)) {
            return $this->resolveCompiled($this->compiled, $id);
        }

        $binding = $this->bindings->find($id);

        if ($binding instanceof Binding) {
            return $this->resolveBinding($binding);
        }

        if ($this->compiled instanceof CompiledBindings && $this->compiled->autowires($id)) {
            return $this->resolveCompiled($this->compiled, $id);
        }

        if ($this->isAutowirable($id)) {
            /** @var class-string $id isAutowirable() checks class_exists(); the analysers do not carry a narrowing out of a method that does more than check a type (E-077) */
            return $this->decorated($id, $this->builder()->build($id, $this));
        }

        throw class_exists($id) ? NotFoundException::notInstantiable($id) : NotFoundException::serviceNotFound($id);
    }

    private function resolveCompiled(CompiledDefinitions $compiled, string $id): mixed
    {
        if (null !== $this->direct && ! $this->marked && ! \Fiber::getCurrent() instanceof \Fiber) {
            return null === $this->entered ? $this->enter(compiled: $compiled, id: $id, direct: $this->direct) : $this->direct->build($compiled, $id);
        }

        $this->asking ??= ResolutionContext::asking(container: $this, builder: $this->builder(), shared: $this->singletons, replaced: $this->replaced);
        $service = $compiled->resolve($id, $this->asking);

        if (! $this->asking->built($id)) {
            return $service;
        }

        $service = $this->decorated($id, $service);

        // Of two Fibers, the first to finish gives the one kept. One whose id was given away meanwhile goes only to who asked for it.
        return isset($this->replaced[$id]) ? $service : $this->singletons[$id] ??= $service;
    }

    /** A class that was compiled without a binding is asked for first. */
    private function enter(CompiledDefinitions $compiled, string $id, ResolutionContext $direct): mixed
    {
        $this->entered = $id;

        try {
            return $compiled->resolve($id, $direct);
        } finally {
            $this->entered = null;
        }
    }

    private function resolveBinding(Binding $binding): mixed
    {
        if (Scope::Transient === $binding->scope) {
            return $this->decorated($binding->id, $this->build($binding));
        }

        if (Scope::Scoped === $binding->scope) {
            $this->refuseCaptive(id: $binding->id, scope: (string) $binding->scopeName);

            return $this->scopes->remember(
                scope: (string) $binding->scopeName,
                id: $binding->id,
                factory: fn(): mixed => $this->decorated($binding->id, $this->build($binding)),
            );
        }

        ++$this->keeping;

        try {
            $service = $this->decorated($binding->id, $this->build($binding));
        } finally {
            --$this->keeping;
        }

        // Two Fibers may have built it at once: the first to finish is the one kept.
        return $this->stands($binding) ? $this->singletons[$binding->id] ??= $service : $service;
    }

    /** @return list<string> The services under construction, each of which will hold the next one; empty when none of them can be shared. */
    private function linked(): array
    {
        return $this->keeping > 0 || ([] !== $this->resolving && $this->compiled instanceof CompiledDefinitions && $this->mayKeepCompiled())
            ? $this->stack()->linked(debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT))
            : [];
    }

    /** Whether a shared compiled service, which $keeping does not count, may be under construction. */
    private function mayKeepCompiled(): bool
    {
        return array_any(
            $this->resolving,
            fn(bool $mark, int|string $id): bool => Scope::Singleton === $this->scopeOf((string) $id) || $this->isNewsToCompiled((string) $id),
        );
    }

    /** Whether a compiled service, which has no mark, may be waiting for one that the compiler did not see: a provider bound it later. */
    private function isNewsToCompiled(string $id): bool
    {
        return null !== $this->entered && ! $this->compiles($id) && ! \in_array(needle: $id, haystack: $this->compiled?->runtimeBindings() ?? [], strict: true);
    }

    /**
     * @param list<string> $holders Each holds the next one.
     *
     * @return list<string> Those from the shared service on; empty when none of them is kept longer than a scope.
     */
    private function fromShared(array $holders): array
    {
        for ($at = \count($holders) - 1; $at >= 0; $at--) {
            $scope = $this->scopeOf($holders[$at]);

            if (Scope::Transient !== $scope) {
                return Scope::Singleton === $scope ? \array_slice($holders, $at) : [];
            }
        }

        return [];
    }

    private function scopeOf(string $id): Scope
    {
        $binding = $this->bindings->find($id) ?? $this->compiledBinding($id);

        return $binding instanceof Binding ? $binding->scope : Scope::Transient;
    }

    /** Whether nothing took the place of the binding while its service was being built. */
    private function stands(Binding $binding): bool
    {
        return ! \array_key_exists($binding->id, $this->instances)
            && $this->bindings->find($binding->id)?->concrete === $binding->concrete;
    }

    private function build(Binding $binding): mixed
    {
        $concrete = $binding->concrete;

        if ($concrete instanceof \Closure) {
            return $this->invokeFactory($binding->id, $concrete);
        }

        if (\is_object($concrete)) {
            return $concrete;
        }

        if (ConcreteKind::Alias === $binding->kind) {
            return $this->singletons[$concrete] ?? $this->get($concrete);
        }

        /** @var class-string $concrete the analysers cannot tie the kind of a binding to the type of its concrete; Binding validates a ClassName at construction (E-077) */
        $this->builder ??= new InstanceBuilder();

        if (! $binding->lazy) {
            return $this->builder->build($concrete, $this);
        }

        return 0 === $this->keeping && null === $this->compiled ? $this->builder->lazy($concrete, $this) : $this->buildLater($concrete);
    }

    /**
     * @param list<string> $holders From the shared service that holds the lazy one to the lazy one; ResolutionStack reads them from the stack.
     * @param class-string $class
     *
     * @return list<mixed>
     */
    private function argumentsOf(array $holders, string $class): array
    {
        ++$this->keeping;

        try {
            return $this->builder()->resolver()->resolveParameters($class, $this);
        } finally {
            --$this->keeping;
        }
    }

    private function decorated(string $id, mixed $instance): mixed
    {
        return null === $this->builder || null === $this->builder->decorators
            ? $instance
            : $this->builder->decorate(id: $id, instance: $instance, container: $this);
    }

    private function builder(): InstanceBuilder
    {
        return $this->builder ??= new InstanceBuilder();
    }

    private function invokeFactory(string $id, \Closure $factory): mixed
    {
        try {
            return $factory($this);
        } catch (DependencyInjectionException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw ContainerException::factoryError($id, $exception);
        }
    }

    /** @phpstan-assert-if-true DeferredProvider $provider */
    private function isDeferred(ServiceProvider $provider): bool
    {
        return $provider instanceof DeferredProvider && [] !== $provider->provides();
    }

    private function registerDeferred(DeferredProvider $provider): void
    {
        foreach ($provider->provides() as $id) {
            if (($this->deferred[$id] ?? null) === $provider) {
                unset($this->deferred[$id]);
            }
        }

        $provider->register($this);
        $provider->boot();
    }

    /**
     * @param callable|string $concrete
     *
     * @return \Closure|string Factory closure, class name or alias id.
     */
    private function concreteFor(string $abstract, callable|string $concrete): \Closure|string
    {
        if (! \is_string($concrete)) {
            return $concrete(...);
        }

        if (class_exists($concrete) || ! str_contains($concrete, '::')) {
            return $concrete;
        }

        if (! \is_callable($concrete)) {
            throw BindingException::notAStaticFactory($abstract, $concrete);
        }

        return $concrete(...);
    }

    /** Binding checks that the class can be built, so asking here as well would read it twice. */
    private function selfBinding(string $abstract, Scope $scope, ?string $scopeName = null): Binding
    {
        if (! class_exists($abstract) && ! interface_exists($abstract)) {
            throw BindingException::idNotInstantiable($abstract);
        }

        try {
            return new Binding(id: $abstract, concrete: $abstract, scope: $scope, scopeName: $scopeName);
        } catch (BindingException $exception) {
            throw DiCode::InvalidConcrete->value === $exception->getCode() ? BindingException::interfaceWithoutConcrete($abstract) : $exception;
        }
    }

    /** Constant arrays of the compiled class: the registries hold them as they are. */
    private function restore(CompiledTables $compiled): void
    {
        $decorators = $compiled->decorators();
        $contextual = $compiled->contextualBindings();

        if ([] !== $decorators) {
            $this->builder()->decorators()->restoreAll($decorators);
        }

        if ([] !== $contextual) {
            $this->builder()->contextual()->restoreAll($contextual);
        }
    }

    /** @return class-string */
    private function classFor(string $id): string
    {
        $seen = [];
        $current = $id;

        while (null !== $concrete = $this->concreteOf($current, $id)) {
            if (class_exists($concrete)) {
                return $concrete;
            }

            $seen[$current] = true;
            $current = $concrete;

            if (isset($seen[$current])) {
                throw CircularDependencyException::detected([...array_keys($seen), $current]);
            }
        }

        if (class_exists($current) && $this->isAutowirable($current)) {
            return $current;
        }

        if (\array_key_exists($current, $this->instances) || isset(self::SELF[$current])) {
            throw BindingException::overridesNeedAClassBinding($id);
        }

        throw class_exists($current) ? NotFoundException::notInstantiable($current) : NotFoundException::serviceNotFound($current);
    }

    /** The class that $current is bound to, or the id that it stands for; null without a binding. */
    private function concreteOf(string $current, string $asked): ?string
    {
        $binding = $this->bindings->find($current);

        if (null === $binding && $this->compiled instanceof CompiledTables) {
            return $this->compiled->concrete($current);
        }

        $concrete = ($binding ?? $this->compiledBinding($current))?->concrete;

        return null === $concrete || \is_string($concrete) ? $concrete : throw BindingException::overridesNeedAClassBinding($asked);
    }

    private function isAutowirable(string $id): bool
    {
        if (isset($this->autowirable[$id])) {
            return $this->autowirable[$id];
        }

        if (! class_exists($id)) {
            return false;
        }

        return $this->autowirable[$id] = new \ReflectionClass($id)->isInstantiable();
    }
}
