<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Core\Resolution\InstanceBuilder;
use KaririCode\DependencyInjection\Core\Scope\ScopeRegistry;
use KaririCode\DependencyInjection\Exception\NotFoundException;

/**
 * What compiled code sees of the container, so that the container stays
 * final and its public API does not grow.
 *
 * In a direct context compiled services build each other and keep shared
 * ones in the container's own array, which the generated methods hand to each
 * other by reference. In an asking context every dependency
 * goes through Container::get(), which has something to add to each one: an
 * event, a decorator or a value registered at run time, or the rules for
 * Fibers (ADR-013). A direct context starts to ask when a service changes the
 * container while a graph is under construction.
 *
 * Preconditions: built by Container only.
 *
 * Thread-safety: shares the container's caches; the container uses the
 * asking context inside a Fiber.
 *
 * Side effects: fills the container's caches, builds services and applies
 * decorators.
 *
 * Example:
 *
 *     return $s['report'] = new \App\Report($s['clock'] ?? $this->service1($c, $s));
 *
 * References: Spec V4.3.3 §6.1 (final concrete classes); ADR-002, ADR-013,
 * ADR-015.
 *
 * @internal Consumed by generated code only.
 *
 * @since 4.0.0
 */
final class ResolutionContext
{
    /** @var array<string, mixed>|AskedServices The generated methods hold it by reference, as $s. */
    public array|AskedServices $shared = [];

    public private(set) bool $direct = true;

    /** Whether the shared services are decorated here, and not by the container that asks for each. */
    private bool $decorates = true;

    /** The container's own, by reference: the first of the two that needs it creates it. */
    private ?InstanceBuilder $builder = null;

    private ?ScopeRegistry $scopes = null;

    /** A bit for each service under construction that is asking for something at run time. */
    private string $askers = '';

    /** @var array<string, string>|null Service → the bits of what it needs; null when the constructor of a compiled service may be what is running. */
    private ?array $needs = null;

    /**
     * The container is held weakly: it owns this object, and a cycle between
     * the two would keep a discarded container until PHP collects cycles.
     *
     * @param \WeakReference<Container> $container
     */
    private function __construct(
        private readonly \WeakReference $container,
    ) {}

    /**
     * @param InstanceBuilder|null $builder The container's own, by reference.
     * @param array<string, mixed> $shared  The container's own array, by reference.
     */
    public static function direct(Container $container, ?InstanceBuilder &$builder, array &$shared): self
    {
        $context = new self(\WeakReference::create($container));
        $context->builder = &$builder;
        $context->shared = &$shared;

        return $context;
    }

    /**
     * @param array<string, mixed> $shared   The container's own array, by reference.
     * @param array<string, true>  $replaced Ids whose compiled definition no longer counts, by reference.
     */
    public static function asking(Container $container, InstanceBuilder $builder, array &$shared, array &$replaced): self
    {
        $owner = \WeakReference::create($container);
        $context = new self($owner);
        $context->direct = false;
        $context->decorates = false;
        $context->builder = $builder;
        $context->shared = new AskedServices(container: $owner, shared: $shared, replaced: $replaced, keeps: false);

        return $context;
    }

    /**
     * The generated methods that are running hold this context and a
     * reference to $shared: what they have still to build asks the container
     * from here on, and finish() what they are building.
     *
     * @param array<string, mixed> $shared   The container's own array, by reference, which $shared must no longer be.
     * @param array<string, true>  $replaced Ids whose compiled definition no longer counts, by reference.
     */
    public function ask(array &$shared, array &$replaced): void
    {
        $this->direct = false;
        $this->shared = new AskedServices(container: $this->container, shared: $shared, replaced: $replaced, keeps: true);
    }

    /** @param array<string, mixed> $shared Where the container's own array is now, by reference. */
    public function follow(array &$shared): void
    {
        if ($this->shared instanceof AskedServices) {
            $this->shared->follow($shared);
        }
    }

    /** Whether the generated method that has just returned was that of a shared service, in an asking context. */
    public function built(string $id): bool
    {
        return $this->shared instanceof AskedServices && $id === $this->shared->assigned;
    }

    /**
     * @param string                $asker The bit of the service that asks; a class that an earlier release generated does not say it.
     * @param array<string, string> $needs Service → the bits of what it needs.
     */
    public function get(string $id, string $asker = '', array $needs = []): mixed
    {
        $askers = $this->askers;
        $before = $this->needs;
        $this->askers |= $asker;
        $this->needs = '' === $asker ? null : $needs;

        try {
            return $this->owner()->get($id);
        } finally {
            $this->askers = $askers;
            $this->needs = $before;
        }
    }

    public function has(string $id): bool
    {
        return $this->owner()->has($id);
    }

    /**
     * Called by classes that a release before 5.2 generated.
     *
     * @param \Closure(): mixed $factory
     */
    public function singleton(string $id, \Closure $factory): mixed
    {
        $service = $factory();

        return $this->shared instanceof AskedServices ? $this->shared->keep($id, $service) : $service;
    }

    /** @param \Closure(): mixed $factory */
    public function scoped(string $scope, string $id, \Closure $factory): mixed
    {
        $this->scopes ??= $this->owner()->scopes;

        return $this->scopes->remember(scope: $scope, id: $id, factory: $factory);
    }

    /** Decorates a shared service, unless the container does it when it keeps the one it asked for. */
    public function finish(string $id, mixed $instance): mixed
    {
        return $this->decorates ? $this->decorate($id, $instance) : $instance;
    }

    public function decorate(string $id, mixed $instance): mixed
    {
        return null === $this->builder ? $instance : $this->builder->decorate(id: $id, instance: $instance, container: $this->owner());
    }

    /** @param class-string $class */
    public function lazy(string $class): object
    {
        return $this->builder()->lazy($class, $this->owner());
    }

    /**
     * @param class-string          $class
     * @param string                $asker As in get().
     * @param array<string, string> $needs As in get().
     */
    public function autowire(string $class, string $asker = '', array $needs = []): object
    {
        return $this->under(
            askers: $asker,
            needs: '' === $asker ? null : $needs,
            build: fn(): object => $this->builder()->build($class, $this->owner()),
        );
    }

    /**
     * Runs the constructor of a service that takes the container. Its bit says who asks, as when it asks for a factory.
     *
     * @param class-string          $class
     * @param list<mixed>           $arguments
     * @param array<string, string> $needs     As in get().
     */
    public function construct(string $class, array $arguments, string $asker, array $needs): object
    {
        $askers = $this->askers;
        $before = $this->needs;
        $this->askers |= $asker;
        $this->needs = $needs;

        try {
            /** @psalm-suppress MixedMethodCall As in InstanceBuilder::build() (E-077) */
            return new $class(...$arguments);
        } finally {
            $this->askers = $askers;
            $this->needs = $before;
        }
    }

    /** Whether building $id could ask for a service that is under construction: when in doubt, it could. */
    public function mayNeed(string $id): bool
    {
        return null === $this->needs || '' !== trim(($this->needs[$id] ?? '') & $this->askers, "\0");
    }

    /**
     * @template T
     *
     * @param string                     $askers The bits of what is under construction.
     * @param array<string, string>|null $needs  As in mayNeed(): null when the constructor of a compiled service may be asking.
     * @param \Closure(): T              $build
     *
     * @return T
     */
    public function under(string $askers, ?array $needs, \Closure $build): mixed
    {
        [$askersBefore, $needsBefore] = [$this->askers, $this->needs];
        $this->askers |= $askers;
        $this->needs = $needs;

        try {
            return $build();
        } finally {
            [$this->askers, $this->needs] = [$askersBefore, $needsBefore];
        }
    }

    /** Builds what was asked for while another service is under construction. */
    public function build(CompiledDefinitions $compiled, string $id): mixed
    {
        $needs = $this->needs;
        $this->needs = null;

        try {
            return $compiled->resolve($id, $this);
        } finally {
            $this->needs = $needs;
        }
    }

    /**
     * Two containers may share one object of compiled definitions; their contexts tell them apart.
     *
     * @param \WeakReference<Container> $container PHP gives one reference to each object.
     */
    public function serves(\WeakReference $container): bool
    {
        return $this->container === $container;
    }

    private function builder(): InstanceBuilder
    {
        return $this->builder ??= new InstanceBuilder();
    }

    private function owner(): Container
    {
        return $this->container->get() ?? throw NotFoundException::serviceNotFound(Container::class);
    }
}
