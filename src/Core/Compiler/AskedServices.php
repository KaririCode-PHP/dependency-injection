<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Exception\BindingException;

/**
 * Stands in for the array of shared services when compiled code must ask
 * the container: the generated `$c->shared['id'] ?? …` then takes what get()
 * gives, and `$c->shared['id'] = …` keeps the service with its decorators.
 *
 * Preconditions: compiled code reads and assigns; it does not unset (3102).
 *
 * Thread-safety: of the objects that several Fibers built for one id, the
 * first to finish is the one kept (ADR-013).
 *
 * Side effects: those of Container::get(); an assignment changes the
 * container's array of shared services.
 *
 * Example:
 *
 *     $services = new AskedServices($context, $shared);
 *     $clock = $services['clock']; // $container->get('clock')
 *
 * References: ADR-013.
 *
 * @since 5.2.0
 *
 * @internal Used by ResolutionContext.
 *
 * @implements \ArrayAccess<string, mixed>
 */
final class AskedServices implements \ArrayAccess
{
    /** @param array<string, mixed> $shared The container's own array, by reference. */
    public function __construct(
        private readonly ResolutionContext $context,
        private array &$shared,
    ) {}

    public function keep(string $id, mixed $service): mixed
    {
        return $this->shared[$id] ??= $service;
    }

    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return true;
    }

    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        return $this->context->get($offset);
    }

    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $id = $offset ?? throw BindingException::emptyId();
        $this->keep($id, $this->context->decorate($id, $value));
    }

    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw BindingException::frozenContainer($offset);
    }
}
