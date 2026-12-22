<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

/** Its logger is built before the hook runs. */
final class Graph
{
    public function __construct(
        public readonly Before $before,
        public readonly Hooked $hooked,
        public readonly After $after,
    ) {}
}
