<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Contract\Exception\Configuration;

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
 * References: Spec V4.3.3 §8.4 (Configuration family).
 *
 * @since 4.0.0
 */
final class AttributeException extends DependencyInjectionException implements Configuration
{
    /** @param list<string> $attributes */
    public static function conflictingLifecycle(string $class, array $attributes): self
    {
        return new self(
            "'{$class}' declares conflicting lifecycle attributes: " . implode(', ', $attributes) . '.',
            3160,
        );
    }

    public static function classNotFound(string $class): self
    {
        return new self("Cannot register '{$class}': class does not exist.", 3161);
    }

    public static function missingLifecycle(string $class, string $attribute): self
    {
        return new self(
            "'{$class}' uses #[{$attribute}] without #[Singleton], #[Scoped] or #[Transient].",
            3162,
        );
    }
}
