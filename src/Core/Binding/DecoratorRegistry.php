<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Binding;

use KaririCode\DependencyInjection\Exception\BindingException;

/**
 * Decorator chains per service id, validated at registration. Those of a
 * compiled container were validated when compiling, so their classes are not
 * loaded until something uses the chain.
 *
 * Preconditions: a decorator is an instantiable class whose first constructor
 * parameter receives the decorated instance (3106 otherwise). Chains apply in
 * ascending priority; equal priorities keep registration order. Writes after
 * freeze() throw 3102.
 *
 * Thread-safety: written during boot, read afterwards; the sorted chain is
 * cached until the next registration.
 *
 * Side effects: register(), restore() and freeze() change the registry.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Binding\DecoratorRegistry;
 *
 * final class TimestampLogger
 * {
 *     public function __construct(private object $inner) {}
 * }
 * final class MaskingLogger
 * {
 *     public function __construct(private object $inner) {}
 * }
 *
 * $registry = new DecoratorRegistry();
 * $registry->register('logger', TimestampLogger::class, priority: 20);
 * $registry->register('logger', MaskingLogger::class, priority: 10);
 *
 * assert(array_column($registry->chainFor('logger'), 'class') === [
 *     MaskingLogger::class,
 *     TimestampLogger::class,
 * ]);
 * ```
 *
 * References: Gamma et al., Design Patterns (1994), Decorator; ADR-002,
 * ADR-015.
 *
 * @since 4.0.0
 *
 * @api
 */
final class DecoratorRegistry
{
    /** @var array<string, list<array{class: class-string, priority: int, parameter: string}>> */
    private array $chains = [];

    /** @var array<string, list<array{string, int}>> Class and priority of the decorators that were compiled. */
    private array $restored = [];

    /** @var array<string, list<array{class: class-string, priority: int, parameter: string}>> */
    private array $sorted = [];

    private bool $frozen = false;

    public function register(string $serviceId, string $decoratorClass, int $priority = 0): void
    {
        if ($this->frozen) {
            throw BindingException::decoratorAfterFreeze($decoratorClass, $serviceId);
        }

        $this->chains[$serviceId][] = $this->validated($decoratorClass, $priority);
        unset($this->sorted[$serviceId]);
    }

    /**
     * Registers again a decorator that was validated when compiling. It comes
     * before those of register(), and its class is loaded when it is used.
     *
     * @internal
     *
     * @since 5.4.0
     */
    public function restore(string $serviceId, string $decoratorClass, int $priority): void
    {
        $this->restored[$serviceId][] = [$decoratorClass, $priority];
    }

    /**
     * Takes the decorators of a compiled class, as restore() does for one.
     *
     * @internal
     *
     * @since 5.5.0
     *
     * @param array<string, list<array{string, int}>> $restored service id → class and priority of each
     */
    public function restoreAll(array $restored): void
    {
        $this->restored = $restored;
    }

    public function has(string $serviceId): bool
    {
        return isset($this->chains[$serviceId]) || isset($this->restored[$serviceId]);
    }

    /**
     * @return list<array{class: class-string, priority: int, parameter: string}> Innermost first.
     */
    public function chainFor(string $serviceId): array
    {
        if (isset($this->sorted[$serviceId])) {
            return $this->sorted[$serviceId];
        }

        $chain = $this->chain($serviceId);
        usort($chain, static fn(array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $this->sorted[$serviceId] = $chain;
    }

    /** @return array<string, list<array{class: class-string, priority: int, parameter: string}>> */
    public function all(): array
    {
        $all = [];

        foreach (array_map(\strval(...), array_keys($this->restored + $this->chains)) as $serviceId) {
            $all[$serviceId] = $this->chain($serviceId);
        }

        return $all;
    }

    public function freeze(): void
    {
        $this->frozen = true;
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }

    // ── Internals ────────────────────────────────────────────────────────

    /** @return list<array{class: class-string, priority: int, parameter: string}> In the order of registration. */
    private function chain(string $serviceId): array
    {
        $restored = array_map(fn(array $decorator): array => $this->validated(...$decorator), $this->restored[$serviceId] ?? []);

        return [...$restored, ...$this->chains[$serviceId] ?? []];
    }

    /** @return array{class: class-string, priority: int, parameter: string} */
    private function validated(string $decoratorClass, int $priority): array
    {
        if (! class_exists($decoratorClass)) {
            throw BindingException::decoratorNotFound($decoratorClass);
        }

        if (! new \ReflectionClass($decoratorClass)->isInstantiable()) {
            throw BindingException::decoratorNotInstantiable($decoratorClass);
        }

        return ['class' => $decoratorClass, 'priority' => $priority, 'parameter' => $this->innerParameter($decoratorClass)];
    }

    /** @param class-string $decoratorClass */
    private function innerParameter(string $decoratorClass): string
    {
        $constructor = new \ReflectionClass($decoratorClass)->getConstructor();
        $first = $constructor?->getParameters()[0] ?? null;

        if (null === $first) {
            throw BindingException::decoratorWithoutInner($decoratorClass);
        }

        return $first->getName();
    }
}
