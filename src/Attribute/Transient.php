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
 *     #[Transient]
 *     final class CommandHandler {}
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
