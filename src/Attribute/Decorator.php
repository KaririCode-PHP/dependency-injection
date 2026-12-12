<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Attribute;

/**
 * Registers the class as a decorator of another service when it is
 * discovered through ClassDiscoveryBridge.
 *
 * Preconditions: the first constructor parameter receives the decorated
 * instance; the remaining parameters are auto-wired. Chains apply in ascending
 * priority, so the highest priority ends up outermost.
 *
 * Thread-safety: immutable attribute value.
 *
 * Side effects: none; ClassDiscoveryBridge reads it at boot.
 *
 * Example:
 *
 *     #[Decorator(LoggerInterface::class, priority: 10)]
 *     final class CachingLogger implements LoggerInterface
 *     {
 *         public function __construct(private LoggerInterface $inner) {}
 *     }
 *
 * References: Gamma et al., Design Patterns (1994), Decorator.
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Decorator
{
    public function __construct(
        public string $decorates,
        public int $priority = 0,
    ) {}
}
