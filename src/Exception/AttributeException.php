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
 * What a handler reads is typed data: `$class`, `$attributes` and
 * `$attribute` (Specification 4.8.1 §8.4; ADR-010).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     #[Singleton] #[Transient] final class Clock {} // 3160
 *
 * References: Specification 4.8.1 §8.4 (Configuration family); kariricode/exception
 * ConfigurationException; ADR-009; ADR-010.
 *
 * @since 4.0.0
 *
 * @api
 */
final class AttributeException extends ConfigurationFailure implements DependencyInjectionException
{
    /** The class whose attributes are wrong or that does not exist. */
    public private(set) ?string $class = null;

    /** @var list<string> The lifecycle attributes that conflict. */
    public private(set) array $attributes = [];

    /** The attribute used without a lifecycle. */
    public private(set) ?string $attribute = null;

    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    /** @param list<string> $attributes */
    public static function conflictingLifecycle(string $class, array $attributes): self
    {
        $conflict = new self(DiCode::ConflictingLifecycle, "'{$class}' declares conflicting lifecycle attributes: " . implode(', ', $attributes) . '.');
        $conflict->class = $class;
        $conflict->attributes = $attributes;

        return $conflict;
    }

    public static function classNotFound(string $class): self
    {
        $missing = new self(DiCode::AttributedClassNotFound, "Cannot register '{$class}': class does not exist.");
        $missing->class = $class;

        return $missing;
    }

    public static function missingLifecycle(string $class, string $attribute): self
    {
        $missing = new self(DiCode::MissingLifecycle, "'{$class}' uses #[{$attribute}] without #[Singleton], #[Scoped] or #[Transient].");
        $missing->class = $class;
        $missing->attribute = $attribute;

        return $missing;
    }
}
