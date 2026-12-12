<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ContainerException as ContainerFailure;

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
 * References: Spec V4.3.3 §8.4 (ContainerFailure family); kariricode/exception
 * ContainerException; ADR-004; ADR-009.
 *
 * @since 4.0.0
 *
 * @api
 */
final class CircularDependencyException extends ContainerFailure implements DependencyInjectionException
{
    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    /** @param list<string> $chain Resolution path, first element to the repeated one. */
    public static function detected(array $chain): self
    {
        return new self(DiCode::CircularDependency, 'Circular dependency detected: ' . implode(' → ', $chain) . '.');
    }
}
