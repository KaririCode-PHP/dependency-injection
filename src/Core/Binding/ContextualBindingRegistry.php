<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Binding;

use KaririCode\DependencyInjection\Exception\BindingException;
use Psr\Container\ContainerInterface;

/**
 * "When <consumer> needs <dependency>, give <concrete>" overrides, consulted
 * before the global binding of the dependency.
 *
 * Preconditions: keyed by consumer class and dependency type; writes after
 * freeze() throw 3102; find() returns null when no override exists (E-036).
 *
 * Thread-safety: written during boot, read afterwards.
 *
 * Side effects: set() and freeze() change the registry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Binding\ContextualBindingRegistry;
 *
 * $registry = new ContextualBindingRegistry();
 * $registry->set('ReportController', 'Store', 'MemoryStore');
 *
 * assert($registry->find('ReportController', 'Store') === 'MemoryStore');
 * assert($registry->find('OrderController', 'Store') === null);
 * ```
 *
 * References: Spec V4.3.3 §9.3 (E-036); Laravel, "Contextual Binding".
 *
 * @see https://laravel.com/docs/container#contextual-binding
 *
 * @since 4.0.0
 *
 * @api
 */
final class ContextualBindingRegistry
{
    /** @var array<string, array<string, string|\Closure(ContainerInterface): mixed>> */
    private array $bindings = [];

    private bool $frozen = false;

    /** @param string|\Closure(ContainerInterface): mixed $concrete */
    public function set(string $consumer, string $dependency, string|\Closure $concrete): void
    {
        if ($this->frozen) {
            throw BindingException::contextualBindingAfterFreeze($consumer, $dependency);
        }

        $this->bindings[$consumer][$dependency] = $concrete;
    }

    /**
     * Takes the contextual bindings of a compiled class.
     *
     * @internal
     *
     * @since 5.5.0
     *
     * @param array<string, array<string, string>> $bindings consumer → dependency → class or id
     */
    public function restoreAll(array $bindings): void
    {
        $this->bindings = $bindings;
    }

    /** @return string|\Closure(ContainerInterface): mixed|null */
    public function find(string $consumer, string $dependency): string|\Closure|null
    {
        return $this->bindings[$consumer][$dependency] ?? null;
    }

    public function has(string $consumer, string $dependency): bool
    {
        return isset($this->bindings[$consumer][$dependency]);
    }

    /** @return array<string, array<string, string|\Closure(ContainerInterface): mixed>> */
    public function all(): array
    {
        return $this->bindings;
    }

    public function freeze(): void
    {
        $this->frozen = true;
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }
}
