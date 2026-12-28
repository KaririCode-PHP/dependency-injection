<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Attribute;

/**
 * Adds a tag to a discovered service, so Container::tagged() returns it
 * with the other services that carry the same tag.
 *
 * Preconditions: repeatable; requires a lifecycle attribute on the same class
 * (AttributeException 3162 otherwise).
 *
 * Thread-safety: immutable attribute value.
 *
 * Side effects: none; ClassDiscoveryBridge reads it at boot.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Attribute\Singleton;
 * use KaririCode\DependencyInjection\Attribute\Tagged;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
 *
 * #[Singleton]
 * #[Tagged('checkout.rule')]
 * final class MinimumOrderRule {}
 *
 * $container = new Container();
 * (new ClassDiscoveryBridge($container))->registerFromClassNames([MinimumOrderRule::class]);
 *
 * $rules = $container->tagged('checkout.rule');
 *
 * assert(count($rules) === 1 && $rules[0] instanceof MinimumOrderRule);
 * ```
 *
 * References: Spec V4.3.3 §28.
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class Tagged
{
    public function __construct(
        public string $tag,
    ) {}
}
