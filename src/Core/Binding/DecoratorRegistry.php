<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Binding;

use KaririCode\DependencyInjection\Exception\BindingException;

/**
 * Decorator chains per service id, validated at registration.
 *
 * Preconditions: a decorator is an instantiable class whose first constructor
 * parameter receives the decorated instance (3106 otherwise). Chains apply in
 * ascending priority; equal priorities keep registration order. Writes after
 * freeze() throw 3102.
 *
 * Thread-safety: written during boot, read afterwards; the sorted chain is
 * cached until the next registration.
 *
 * Side effects: register() and freeze() change the registry.
 *
 * Example:
 *
 *     $registry->register(LoggerInterface::class, TimestampLogger::class, 20);
 *
 * References: Gamma et al., Design Patterns (1994), Decorator; ADR-002.
 *
 * @since 4.0.0
 *
 * @api
 */
final class DecoratorRegistry
{
    /** @var array<string, list<array{class: class-string, priority: int, parameter: string}>> */
    private array $chains = [];

    /** @var array<string, list<array{class: class-string, priority: int, parameter: string}>> */
    private array $sorted = [];

    private bool $frozen = false;

    public function register(string $serviceId, string $decoratorClass, int $priority = 0): void
    {
        if ($this->frozen) {
            throw BindingException::frozenContainer("decorator {$decoratorClass} of {$serviceId}");
        }

        $class = $this->validate($decoratorClass);

        $this->chains[$serviceId][] = [
            'class' => $class,
            'priority' => $priority,
            'parameter' => $this->innerParameter($class),
        ];
        unset($this->sorted[$serviceId]);
    }

    public function has(string $serviceId): bool
    {
        return isset($this->chains[$serviceId]);
    }

    /**
     * @return list<array{class: class-string, priority: int, parameter: string}> Innermost first.
     */
    public function chainFor(string $serviceId): array
    {
        if (isset($this->sorted[$serviceId])) {
            return $this->sorted[$serviceId];
        }

        $chain = $this->chains[$serviceId] ?? [];
        usort($chain, static fn(array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $this->sorted[$serviceId] = $chain;
    }

    /** @return array<string, list<array{class: class-string, priority: int, parameter: string}>> */
    public function all(): array
    {
        return $this->chains;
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

    /** @return class-string */
    private function validate(string $decoratorClass): string
    {
        if (! class_exists($decoratorClass)) {
            throw BindingException::invalidDecorator($decoratorClass, 'class does not exist');
        }

        if (! new \ReflectionClass($decoratorClass)->isInstantiable()) {
            throw BindingException::invalidDecorator($decoratorClass, 'class is not instantiable');
        }

        return $decoratorClass;
    }

    /** @param class-string $decoratorClass */
    private function innerParameter(string $decoratorClass): string
    {
        $constructor = new \ReflectionClass($decoratorClass)->getConstructor();
        $first = $constructor?->getParameters()[0] ?? null;

        if (null === $first) {
            throw BindingException::invalidDecorator(
                $decoratorClass,
                'the first constructor parameter must receive the decorated instance',
            );
        }

        return $first->getName();
    }
}
