<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

/** Decorates anything. */
final class Wrapped
{
    public function __construct(
        public readonly object $inner,
    ) {}
}
