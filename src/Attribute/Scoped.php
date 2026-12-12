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
 *     #[Scoped('request')]
 *     final class RequestContext {}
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
