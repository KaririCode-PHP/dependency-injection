<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Binding;

/**
 * Lifetime of a bound service.
 *
 * Pure enum (E-003): no external contract stores or transmits a scope as a
 * scalar.
 *
 * Preconditions: Scoped bindings carry a scope name; the others never do
 * (enforced by Binding).
 *
 * Thread-safety: enum cases are immutable singletons.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Binding\Binding;
 * use KaririCode\DependencyInjection\Core\Binding\Scope;
 *
 * final class SystemClock {}
 *
 * $binding = new Binding('clock', SystemClock::class, Scope::Singleton);
 *
 * assert($binding->scope->isShared());
 * assert(!Scope::Transient->isShared());
 * ```
 *
 * References: Spec V4.3.3 §10 (pure enums by default), E-003.
 *
 * @since 4.0.0
 *
 * @api
 */
enum Scope
{
    /** New instance on every resolution. */
    case Transient;

    /** One instance per container. */
    case Singleton;

    /** One instance per active named scope (request, tenant, job...). */
    case Scoped;

    public function isShared(): bool
    {
        return self::Transient !== $this;
    }
}
