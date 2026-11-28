<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Contract\Exception\ContainerFailure;

/**
 * A service requires itself, directly or through other services (code 3150).
 *
 * Preconditions: detected while resolving, whether the cycle runs through
 * constructors, factories, aliases or compiled code; the message lists the
 * whole chain.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     // A needs B, B needs A: "Circular dependency detected: A → B → A."
 *
 * References: Spec V4.3.3 §8.4 (ContainerFailure family); ADR-004.
 *
 * @since 4.0.0
 */
final class CircularDependencyException extends DependencyInjectionException implements ContainerFailure
{
    /** @param list<string> $chain Resolution path, first element to the repeated one. */
    public static function detected(array $chain): self
    {
        return new self('Circular dependency detected: ' . implode(' → ', $chain) . '.', 3150);
    }
}
