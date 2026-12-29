<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Binding;

/**
 * How a binding produces its value, computed once at registration so the
 * resolution path never repeats class_exists() or instanceof checks.
 *
 * Preconditions: assigned by Binding only.
 *
 * Thread-safety: enum cases are immutable singletons.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Binding\Binding;
 * use KaririCode\DependencyInjection\Core\Binding\ConcreteKind;
 *
 * final class SystemClock {}
 *
 * $byClass = new Binding('clock', SystemClock::class);
 * $byFactory = new Binding('now', static fn (): int => 1_700_000_000);
 *
 * assert($byClass->kind === ConcreteKind::ClassName);
 * assert($byFactory->kind === ConcreteKind::Factory);
 * ```
 *
 * References: Spec V4.3.3 §10, E-003.
 *
 * @since 4.0.0
 *
 * @api
 */
enum ConcreteKind
{
    /** Instantiable class name, built by auto-wiring. */
    case ClassName;

    /** Another service id; resolution is delegated to it. */
    case Alias;

    /** Closure invoked with the container. */
    case Factory;

    /** Pre-built object returned as-is. */
    case Instance;
}
