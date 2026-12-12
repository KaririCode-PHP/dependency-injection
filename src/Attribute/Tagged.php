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
 *     #[Singleton]
 *     #[Tagged('middleware')]
 *     final class AuthMiddleware {}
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
