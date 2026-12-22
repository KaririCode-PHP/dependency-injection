<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Discovery;

use KaririCode\DependencyInjection\Attribute\Decorator;

#[Decorator(Clock::class)]
final readonly class LoggedClock implements Clock
{
    public function __construct(
        public Clock $inner,
    ) {}

    public function now(): int
    {
        return $this->inner->now();
    }
}
