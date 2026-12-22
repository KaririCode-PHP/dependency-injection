<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Discovery;

use KaririCode\DependencyInjection\Attribute\Transient;

#[Transient(id: 'timer')]
final readonly class Timer
{
    public function __construct(
        public Clock $clock,
    ) {}
}
