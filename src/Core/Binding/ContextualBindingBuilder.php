<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Binding;

use KaririCode\DependencyInjection\Exception\BindingException;
use Psr\Container\ContainerInterface;

/**
 * Fluent front-end of ContextualBindingRegistry.
 *
 * Preconditions: call when(), then needs(), then give(); give() without both
 * throws BindingException 3104.
 *
 * Thread-safety: short-lived; used by one caller during boot.
 *
 * Side effects: give() writes to the registry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 *
 * interface Store {}
 * final class DiskStore implements Store {}
 * final class MemoryStore implements Store {}
 * final class ReportController
 * {
 *     public function __construct(public Store $store) {}
 * }
 *
 * $container = new Container();
 * $container->bind(Store::class, DiskStore::class);
 * $container->when(ReportController::class)->needs(Store::class)->give(MemoryStore::class);
 *
 * assert($container->get(ReportController::class)->store instanceof MemoryStore);
 * ```
 *
 * References: Spec V4.3.3 §8.5 (fail fast).
 *
 * @since 4.0.0
 *
 * @api
 */
final class ContextualBindingBuilder
{
    private string $consumer = '';
    private string $dependency = '';

    public function __construct(
        private readonly ContextualBindingRegistry $registry,
    ) {}

    public function when(string $consumer): self
    {
        $this->consumer = $consumer;

        return $this;
    }

    public function needs(string $dependency): self
    {
        $this->dependency = $dependency;

        return $this;
    }

    /**
     * @param string|\Closure(ContainerInterface): mixed $concrete Service id, class name or factory.
     *
     * @throws BindingException When when() or needs() was not called first.
     */
    public function give(string|\Closure $concrete): void
    {
        if ('' === $this->consumer || '' === $this->dependency) {
            throw BindingException::incompleteContextualBinding();
        }

        $this->registry->set(consumer: $this->consumer, dependency: $this->dependency, concrete: $concrete);
    }
}
