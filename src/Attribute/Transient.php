<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Attribute;

/**
 * Marks a class as built anew on every resolution when it is registered
 * through ClassDiscoveryBridge.
 *
 * Preconditions: at most one lifecycle attribute per class.
 *
 * Thread-safety: immutable attribute value.
 *
 * Side effects: none; ClassDiscoveryBridge reads it at boot.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Attribute\Transient;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
 *
 * #[Transient]
 * final class PlaceOrderHandler {}
 *
 * $container = new Container();
 * (new ClassDiscoveryBridge($container))->registerFromClassNames([PlaceOrderHandler::class]);
 *
 * assert($container->get(PlaceOrderHandler::class) !== $container->get(PlaceOrderHandler::class));
 * ```
 *
 * References: Spec V4.3.3 §28.
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Transient
{
    public function __construct(
        public ?string $id = null,
    ) {}
}
