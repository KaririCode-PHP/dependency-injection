<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\NotFoundException;

/**
 * Stands in for the array of shared services when compiled code must ask
 * the container: the generated `$s['id'] ?? …` then takes what get() gives, and
 * `$s['id'] = …` tells the container that the service is one to keep.
 *
 * Preconditions: compiled code reads and assigns; it does not unset (3102).
 *
 * Thread-safety: of the objects that several Fibers built for one id, the
 * first to finish is the one kept (ADR-013).
 *
 * Side effects: those of Container::get(). An assignment by a method that
 * began without the container changes its array of shared services, unless a
 * value or a binding took the place of the service meanwhile.
 *
 * Example:
 *
 *     $services = new AskedServices(container: \WeakReference::create($container), shared: $shared, replaced: $replaced, keeps: false);
 *     $clock = $services['clock']; // $container->get('clock')
 *
 * References: ADR-013, ADR-015.
 *
 * @since 5.2.0
 *
 * @internal Used by ResolutionContext.
 *
 * @implements \ArrayAccess<string, mixed>
 */
final class AskedServices implements \ArrayAccess
{
    /** The last id that something was assigned to: the generated method of a shared service ends with it. */
    public private(set) ?string $assigned = null;

    /**
     * The container is held weakly, and the context that owns this object is
     * not held at all: a cycle would keep the services of a discarded
     * container until PHP collects cycles.
     *
     * @param \WeakReference<Container> $container
     * @param array<string, mixed>      $shared   The container's own array, by reference.
     * @param array<string, true>       $replaced Ids whose compiled definition no longer counts, by reference.
     * @param bool                      $keeps    Whether what is assigned is kept here, because it was begun without the container, which otherwise decorates and keeps it.
     */
    public function __construct(
        private readonly \WeakReference $container,
        private array &$shared,
        private array &$replaced,
        private readonly bool $keeps,
    ) {}

    /** @param array<string, mixed> $shared Where the container's own array is now, by reference. */
    public function follow(array &$shared): void
    {
        $this->shared = &$shared;
    }

    public function keep(string $id, mixed $service): mixed
    {
        return isset($this->replaced[$id]) ? $service : $this->shared[$id] ??= $service;
    }

    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return true;
    }

    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        return $this->owner()->get($offset);
    }

    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->assigned = $offset ?? throw BindingException::emptyId();

        if ($this->keeps) {
            $this->keep($this->assigned, $value);
        }
    }

    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw BindingException::frozenContainer($offset);
    }

    private function owner(): Container
    {
        return $this->container->get() ?? throw NotFoundException::serviceNotFound(Container::class);
    }
}
