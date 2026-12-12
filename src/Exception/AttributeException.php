<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * DI attributes on a class cannot be turned into a registration
 * (codes 3160–3169).
 *
 * Preconditions: raised by ClassDiscoveryBridge while services are
 * registered at boot.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     #[Singleton] #[Transient] final class Clock {} // 3160
 *
 * References: Spec V4.3.3 §8.4 (Configuration family); kariricode/exception
 * ConfigurationException; ADR-009.
 *
 * @since 4.0.0
 *
 * @api
 */
final class AttributeException extends ConfigurationFailure implements DependencyInjectionException
{
    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    /** @param list<string> $attributes */
    public static function conflictingLifecycle(string $class, array $attributes): self
    {
        return new self(DiCode::ConflictingLifecycle, "'{$class}' declares conflicting lifecycle attributes: " . implode(', ', $attributes) . '.');
    }

    public static function classNotFound(string $class): self
    {
        return new self(DiCode::AttributedClassNotFound, "Cannot register '{$class}': class does not exist.");
    }

    public static function missingLifecycle(string $class, string $attribute): self
    {
        return new self(DiCode::MissingLifecycle, "'{$class}' uses #[{$attribute}] without #[Singleton], #[Scoped] or #[Transient].");
    }
}
