<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

/** Nothing asks for the logger before the hook runs. */
final class LateGraph
{
    public function __construct(
        public readonly Hooked $hooked,
        public readonly After $after,
    ) {}
}
