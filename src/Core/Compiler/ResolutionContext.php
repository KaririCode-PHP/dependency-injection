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
 * ones in the container's own array. In an asking context every dependency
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
 *     return $c->shared['report'] = new \App\Report($c->shared['clock'] ?? $this->service1($c));
 *
 * References: Spec V4.3.3 §6.1 (final concrete classes); ADR-002, ADR-013.
 *
 * @internal Consumed by generated code only.
 *
 * @since 4.0.0
 */
final class ResolutionContext
{
    /** @var array<string, mixed>|AskedServices */
    public array|AskedServices $shared = [];

    /**
     * The container is held weakly: it owns this object, and a cycle between
     * the two would keep a discarded container until PHP collects cycles.
     *
     * @param \WeakReference<Container> $container
     */
    private function __construct(
        private readonly \WeakReference $container,
        private readonly ScopeRegistry $scopes,
        private readonly InstanceBuilder $builder,
        public private(set) bool $direct,
    ) {}

    /** @param array<string, mixed> $shared The container's own array, by reference. */
    public static function direct(Container $container, InstanceBuilder $builder, array &$shared): self
    {
        $context = new self(container: \WeakReference::create($container), scopes: $container->scopes, builder: $builder, direct: true);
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
        $context = new self(container: $owner, scopes: $container->scopes, builder: $builder, direct: false);
        $context->shared = new AskedServices(container: $owner, shared: $shared, replaced: $replaced, builder: $builder);

        return $context;
    }

    /**
     * The generated methods that are running hold this context: what they
     * have still to build asks the container from here on, and what they are
     * building is finished as it was begun.
     *
     * @param array<string, mixed> $shared   The container's own array, by reference.
     * @param array<string, true>  $replaced Ids whose compiled definition no longer counts, by reference.
     */
    public function ask(array &$shared, array &$replaced): void
    {
        $asked = new AskedServices(container: $this->container, shared: $shared, replaced: $replaced);
        $this->direct = false;
        $this->shared = &$asked;
    }

    public function get(string $id): mixed
    {
        return $this->owner()->get($id);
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
        return $this->scopes->remember(scope: $scope, id: $id, factory: $factory);
    }

    public function decorate(string $id, mixed $instance): mixed
    {
        return $this->builder->decorate(id: $id, instance: $instance, container: $this->owner());
    }

    /** @param class-string $class */
    public function lazy(string $class): object
    {
        return $this->builder->lazy($class, $this->owner());
    }

    /** @param class-string $class */
    public function autowire(string $class): object
    {
        return $this->builder->build($class, $this->owner());
    }

    /** Two containers may share one object of compiled definitions; their contexts tell them apart. */
    public function serves(Container $container): bool
    {
        return $this->container->get() === $container;
    }

    private function owner(): Container
    {
        return $this->container->get() ?? throw NotFoundException::serviceNotFound(Container::class);
    }
}
