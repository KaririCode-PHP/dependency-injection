<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Discovery;

use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\DependencyInjection\Attribute\Tagged;

#[Singleton(id: Clock::class)]
#[Tagged('time')]
#[Tagged('infrastructure')]
final class SystemClock implements Clock
{
    use Ticks;
}
