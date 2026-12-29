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
 * ```php
 * use KaririCode\DependencyInjection\Attribute\Lazy;
 * use KaririCode\DependencyInjection\Attribute\Singleton;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
 *
 * #[Singleton]
 * #[Lazy]
 * final class SalesReport
 * {
 *     public static int $built = 0;
 *     public string $title = 'Sales';
 *     public function __construct() { self::$built++; }
 * }
 *
 * $container = new Container();
 * (new ClassDiscoveryBridge($container))->registerFromClassNames([SalesReport::class]);
 * $report = $container->get(SalesReport::class);
 *
 * assert(SalesReport::$built === 0);
 * assert($report->title === 'Sales' && SalesReport::$built === 1);
 * ```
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
