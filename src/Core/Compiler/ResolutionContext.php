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

    /** The container's own, by reference: the first of the two that needs it creates it. */
    private ?InstanceBuilder $builder = null;

    private ?ScopeRegistry $scopes = null;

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
        $context->builder = $builder;
        $context->shared = new AskedServices(container: $owner, shared: $shared, replaced: $replaced, keeps: false);

        return $context;
    }

    /**
     * The generated methods that are running hold this context and a
     * reference to $shared: what they have still to build asks the container
     * from here on, and what they are building is finished as it was begun.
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
        $this->scopes ??= $this->owner()->scopes;

        return $this->scopes->remember(scope: $scope, id: $id, factory: $factory);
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

    /** @param class-string $class */
    public function autowire(string $class): object
    {
        return $this->builder()->build($class, $this->owner());
    }

    /** Two containers may share one object of compiled definitions; their contexts tell them apart. */
    public function serves(Container $container): bool
    {
        return $this->container->get() === $container;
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
