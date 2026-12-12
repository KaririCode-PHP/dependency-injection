<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Attribute;

/**
 * Registers a discovered service as a PHP 8.4 lazy ghost: its constructor,
 * and the resolution of its dependencies, wait for the first property access.
 *
 * Preconditions: requires a lifecycle attribute on the same class; the class
 * must be user-defined and instantiable. A method that reads no property does
 * not trigger initialisation.
 *
 * Thread-safety: immutable attribute value.
 *
 * Side effects: none; ClassDiscoveryBridge reads it at boot.
 *
 * Example:
 *
 *     #[Singleton]
 *     #[Lazy]
 *     final class ReportGenerator {}
 *
 * References: PHP RFC "Lazy Objects"; ADR-001.
 *
 * @see https://wiki.php.net/rfc/lazy-objects
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Lazy {}
