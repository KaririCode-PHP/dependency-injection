<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\BindingRegistry;
use KaririCode\DependencyInjection\Core\Binding\ConcreteKind;
use KaririCode\DependencyInjection\Core\Binding\ContextualBindingBuilder;
use KaririCode\DependencyInjection\Core\Binding\ContextualBindingRegistry;
use KaririCode\DependencyInjection\Core\Binding\DecoratorRegistry;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Compiler\CompilationSource;
use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\ResolutionContext;
use KaririCode\DependencyInjection\Core\Lazy\LazyFactory;
use KaririCode\DependencyInjection\Core\Resolution\AutoWiringResolver;
use KaririCode\DependencyInjection\Core\Scope\ScopeRegistry;
use KaririCode\DependencyInjection\Event\ResolutionFailed;
use KaririCode\DependencyInjection\Event\ServiceResolved;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Provider\DeferredProvider;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The application's dependency injection container: kariricode/contract's
 * BindableContainer for providers and PSR-11 for everyone else.
 *
 * get() tries, in order: cached singleton → instance() value → deferred
 * provider → compiled definition → binding → auto-wiring. The last three run
 * under an id-level guard, so a cycle through classes, factories, aliases or
 * compiled code raises CircularDependencyException instead of exhausting the
 * stack. NotFoundException is thrown only for the requested id; a missing
 * dependency is ContainerException 3115.
 *
 * Preconditions: bind while providers register and resolve from boot() on.
 * bind() refuses an id that is already bound (3100); replace() overrides it
 * explicitly. freeze() seals bindings, contextual bindings and decorators;
 * instance() stays writable because it holds runtime values.
 *
 * Thread-safety: not coroutine-safe while writing. Resolution fills the
 * singleton cache, so share a container across coroutines only after its
 * singletons are warm, and give every unit of work its own scope.
 *
 * Side effects: bind(), instance() and the other registration methods change
 * configuration; get() may build services, cache singletons and scoped
 * instances, load a deferred provider, and dispatch ServiceResolved or
 * ResolutionFailed through the PSR-14 dispatcher when one is given.
 *
 * Example:
 *
 *     $container = new Container();
 *     $container->bind(LoggerInterface::class, FileLogger::class, singleton: true);
 *     $container->instance('mailer.dsn', 'smtp://localhost');
 *     $mailer = $container->get(SmtpMailer::class); // auto-wired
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
    public readonly BindingRegistry $bindings;

    public readonly ScopeRegistry $scopes;

    /** @var array<string, mixed> shared instances built by the container */
    public private(set) array $singletons = [];

    private readonly ContextualBindingRegistry $contextual;
    private readonly DecoratorRegistry $decorators;
    private readonly AutoWiringResolver $resolver;
    private readonly LazyFactory $lazyFactory;
    private ?CompiledDefinitions $compiled = null;
    private ?ResolutionContext $context = null;

    /** @var array<string, mixed> values registered with instance(), null included */
    private array $instances = [];

    /** @var list<ServiceProvider> */
    private array $providers = [];

    /** @var array<string, DeferredProvider> service id → provider not registered yet */
    private array $deferred = [];

    /** @var array<string, true> ids under resolution, in entry order */
    private array $resolving = [];

    /** @var array<string, bool> */
    private array $autowirable = [];

    private bool $booted = false;

    public function __construct(
        private readonly ?EventDispatcherInterface $events = null,
    ) {
        $this->bindings = new BindingRegistry();
        $this->scopes = new ScopeRegistry();
        $this->contextual = new ContextualBindingRegistry();
        $this->decorators = new DecoratorRegistry();
        $this->resolver = new AutoWiringResolver($this->contextual);
        $this->lazyFactory = new LazyFactory();

        $this->instances[self::class] = $this;
        $this->instances[ContainerInterface::class] = $this;
        $this->instances[BindableContainer::class] = $this;
    }

    /** Container backed by definitions generated with ContainerCompiler. */
    public static function fromCompiled(CompiledDefinitions $compiled, ?EventDispatcherInterface $events = null): self
    {
        $container = new self($events);
        $container->compiled = $compiled;
        $compiled->configure($container);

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
        try {
            return $this->resolve($id);
        } catch (NotFoundException $exception) {
            $failure = $exception->serviceId === $id ? $exception : ContainerException::dependencyNotFound($id, $exception);
        } catch (DependencyInjectionException $exception) {
            $failure = $exception;
        } catch (\Throwable $exception) {
            $failure = ContainerException::resolutionFailed($id, $exception);
        }

        // Outermost call only: resolve() has already released every guard
        // entry of the failed chain, so an empty guard means no caller is
        // still resolving. Kept off the success path on purpose.
        if ([] === $this->resolving) {
            $this->events?->dispatch(new ResolutionFailed(id: $id, code: $failure->getCode(), exception: $failure::class));
        }

        throw $failure;
    }

    #[\Override]
    public function has(string $id): bool
    {
        return isset($this->singletons[$id])
            || \array_key_exists($id, $this->instances)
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
        $this->register(new Binding(
            id: $abstract,
            concrete: $this->concreteFor($abstract, $concrete),
            scope: $singleton ? Scope::Singleton : Scope::Transient,
        ));
    }

    /** Pre-built value of any type, null included; wins over bindings and compiled definitions. */
    #[\Override]
    public function instance(string $abstract, mixed $value): void
    {
        unset($this->singletons[$abstract]);
        $this->scopes->forget($abstract);
        $this->instances[$abstract] = $value;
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
     * One shared instance per active named scope.
     *
     * @param callable|string|null $concrete
     */
    public function scoped(string $abstract, callable|string|null $concrete = null, string $scope = 'request'): void
    {
        $this->register(new Binding(id: $abstract, concrete: $this->concreteFor($abstract, $concrete), scope: Scope::Scoped, scopeName: $scope));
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
    }

    /**
     * Explicit override: swaps the concrete of $abstract, keeping scope,
     * scope name, tags and (for class names) laziness; drops cached instances.
     *
     * @param callable|string $concrete
     */
    public function replace(string $abstract, callable|string $concrete): void
    {
        $existing = $this->bindings->find($abstract);
        $normalised = $this->concreteFor($abstract, $concrete);

        $this->bindings->replace(
            $existing instanceof Binding ? $existing->withConcrete($normalised) : new Binding($abstract, $normalised),
        );

        unset($this->singletons[$abstract]);
        $this->scopes->forget($abstract);
    }

    public function when(string $consumer): ContextualBindingBuilder
    {
        return new ContextualBindingBuilder($this->contextual)->when($consumer);
    }

    /** Adds tags to a bound service; existing tags are kept. */
    public function tag(string $id, string ...$tags): void
    {
        $binding = $this->bindings->find($id) ?? throw BindingException::tagWithoutBinding($id);

        $this->bindings->replace($binding->withTags(...$binding->tags, ...array_values($tags)));
    }

    /** Wraps $serviceId with $decoratorClass (higher priority = outer). */
    public function decorate(string $serviceId, string $decoratorClass, int $priority = 0): void
    {
        $this->decorators->register(serviceId: $serviceId, decoratorClass: $decoratorClass, priority: $priority);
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
     * caches. Aliases are followed and decorators applied.
     *
     * @param array<string, mixed> $parameters
     */
    public function make(string $id, array $parameters = []): mixed
    {
        return $this->applyDecorators($id, $this->buildInstance($this->classFor($id), $parameters));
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

        return $callable(...$this->resolver->resolveArguments(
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
        $this->bindings->freeze();
        $this->contextual->freeze();
        $this->decorators->freeze();

        return new CompilationSource(
            bindings: $this->bindings,
            contextual: $this->contextual,
            decorators: $this->decorators,
            provided: array_map(\strval(...), array_keys($this->instances + $this->deferred)),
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

    private function resolve(string $id): mixed
    {
        if (isset($this->singletons[$id])) {
            return $this->singletons[$id];
        }

        if (\array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (isset($this->deferred[$id])) {
            $this->registerDeferred($this->deferred[$id]);

            return $this->resolve($id);
        }

        if (isset($this->resolving[$id])) {
            throw CircularDependencyException::detected([...array_keys($this->resolving), $id]);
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

    private function resolveEntry(string $id): mixed
    {
        if ($this->compiled instanceof CompiledDefinitions && $this->compiled->has($id)) {
            return $this->compiled->resolve($id, $this->context());
        }

        $binding = $this->bindings->find($id);

        if ($binding instanceof Binding) {
            return $this->resolveBinding($binding);
        }

        if ($this->isAutowirable($id)) {
            /** @var class-string $id isAutowirable() checks class_exists(); the analysers do not carry a narrowing out of a method that does more than check a type (E-077) */
            return $this->applyDecorators($id, $this->buildInstance($id));
        }

        throw class_exists($id) ? NotFoundException::notInstantiable($id) : NotFoundException::serviceNotFound($id);
    }

    private function resolveBinding(Binding $binding): mixed
    {
        return match ($binding->scope) {
            Scope::Transient => $this->buildDecorated($binding),
            Scope::Singleton => $this->cachedSingleton($binding->id, fn(): mixed => $this->buildDecorated($binding)),
            Scope::Scoped => $this->cachedScoped(
                scope: (string) $binding->scopeName,
                id: $binding->id,
                factory: fn(): mixed => $this->buildDecorated($binding),
            ),
        };
    }

    private function buildDecorated(Binding $binding): mixed
    {
        return $this->applyDecorators($binding->id, $this->build($binding));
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
            return $this->resolve($concrete);
        }

        /** @var class-string $concrete the analysers cannot tie the kind of a binding to the type of its concrete; Binding validates a ClassName at construction (E-077) */
        return $binding->lazy ? $this->buildLazy($concrete) : $this->buildInstance($concrete);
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

    /**
     * @param class-string         $class
     * @param array<string, mixed> $overrides
     */
    private function buildInstance(string $class, array $overrides = []): object
    {
        $this->resolver->beginResolving($class);

        try {
            /** @psalm-suppress MixedMethodCall Psalm cannot type the constructor of a class known only as a class-string; building any class is the container's job (E-077) */
            return new $class(...$this->resolver->resolveParameters(class: $class, container: $this, overrides: $overrides));
        } finally {
            $this->resolver->endResolving($class);
        }
    }

    /** @param class-string $class */
    private function buildLazy(string $class): object
    {
        return $this->lazyFactory->lazyConstruct(
            $class,
            fn(): array => $this->resolver->resolveParameters($class, $this),
        );
    }

    /** @param \Closure(): mixed $factory */
    private function cachedSingleton(string $id, \Closure $factory): mixed
    {
        if (isset($this->singletons[$id])) {
            return $this->singletons[$id];
        }

        return $this->singletons[$id] = $factory();
    }

    /** @param \Closure(): mixed $factory */
    private function cachedScoped(string $scope, string $id, \Closure $factory): mixed
    {
        return $this->scopes->remember(scope: $scope, id: $id, factory: $factory);
    }

    private function applyDecorators(string $id, mixed $instance): mixed
    {
        if (! \is_object($instance) || ! $this->decorators->has($id)) {
            return $instance;
        }

        foreach ($this->decorators->chainFor($id) as $decorator) {
            $instance = $this->buildInstance($decorator['class'], [$decorator['parameter'] => $instance]);
        }

        return $instance;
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
     * @param callable|string|null $concrete
     *
     * @return \Closure|string Factory closure, class name or alias id.
     */
    private function concreteFor(string $abstract, callable|string|null $concrete): \Closure|string
    {
        if (null === $concrete) {
            return $this->selfConcrete($abstract);
        }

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

    private function selfConcrete(string $abstract): string
    {
        if ($this->isAutowirable($abstract)) {
            return $abstract;
        }

        throw class_exists($abstract) || interface_exists($abstract)
            ? BindingException::interfaceWithoutConcrete($abstract)
            : BindingException::idNotInstantiable($abstract);
    }

    /** @return class-string */
    private function classFor(string $id): string
    {
        $seen = [];
        $current = $id;

        while (($binding = $this->bindings->find($current)) instanceof Binding) {
            $concrete = $binding->concrete;

            if (! \is_string($concrete)) {
                throw BindingException::overridesNeedAClassBinding($id);
            }

            if (ConcreteKind::ClassName === $binding->kind && class_exists($concrete)) {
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

        throw class_exists($current) ? NotFoundException::notInstantiable($current) : NotFoundException::serviceNotFound($current);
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

    private function context(): ResolutionContext
    {
        return $this->context ??= new ResolutionContext(
            get: $this->get(...),
            has: $this->has(...),
            singleton: $this->cachedSingleton(...),
            scoped: $this->cachedScoped(...),
            decorate: $this->applyDecorators(...),
            lazy: $this->buildLazy(...),
            autowire: $this->buildInstance(...),
            decorators: $this->decorators,
        );
    }
}
