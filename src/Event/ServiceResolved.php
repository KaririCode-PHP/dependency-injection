<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Event;

/**
 * A service was built or taken from a scope cache by get().
 *
 * Dispatched through the PSR-14 dispatcher given to the container, after the
 * resolution guard is released. Cached singletons and instance() values are
 * not reported: they cost a lookup, not a build.
 *
 * Preconditions: $nanoseconds is the wall time of the build measured with
 * hrtime(), dependencies included.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $listener = static fn(ServiceResolved $e) => $histogram->record($e->nanoseconds, ['service' => $e->id]);
 *
 * References: ARFA 1.3 P5 (metrics and traces derive from the event);
 * PHP-FIG PSR-14; ADR-006.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class ServiceResolved
{
    public function __construct(
        public string $id,
        public int $nanoseconds,
    ) {}
}
