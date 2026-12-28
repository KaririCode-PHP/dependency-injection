<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Attribute;

/**
 * Marks a class as one instance per active named scope when it is
 * registered through ClassDiscoveryBridge.
 *
 * Preconditions: the scope must be begun (Container::beginScope()) before the
 * service is resolved; at most one lifecycle attribute per class.
 *
 * Thread-safety: immutable attribute value.
 *
 * Side effects: none; ClassDiscoveryBridge reads it at boot.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Attribute\Scoped;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
 *
 * #[Scoped('request')]
 * final class Cart {}
 *
 * $container = new Container();
 * (new ClassDiscoveryBridge($container))->registerFromClassNames([Cart::class]);
 *
 * $container->beginScope('request');
 * $first = $container->get(Cart::class);
 * assert($container->get(Cart::class) === $first);
 * $container->endScope('request');
 *
 * $container->beginScope('request');
 * assert($container->get(Cart::class) !== $first);
 * ```
 *
 * References: Spec V4.3.3 §12 (state scoped to a unit of work).
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Scoped
{
    public function __construct(
        public string $scope = 'request',
        public ?string $id = null,
    ) {}
}
