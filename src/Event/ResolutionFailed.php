<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Event;

/**
 * A get() call failed; dispatched once, for the outermost call only.
 *
 * Carries the error code and exception class, never the message, so a
 * listener cannot leak user data from a failing factory into telemetry
 * (E-047).
 *
 * Preconditions: $code is in 3100–3169; $exception names a class of
 * KaririCode\DependencyInjection\Exception.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $listener = static fn(ResolutionFailed $e) => $counter->increment(['code' => $e->code]);
 *
 * References: ARFA 1.3 P5; Spec V4.3.3 E-047; PHP-FIG PSR-14; ADR-006.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class ResolutionFailed
{
    /** @param class-string<\Throwable> $exception */
    public function __construct(
        public string $id,
        public int $code,
        public string $exception,
    ) {}
}
