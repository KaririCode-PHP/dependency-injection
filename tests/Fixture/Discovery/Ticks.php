<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Discovery;

trait Ticks
{
    public function now(): int
    {
        return hrtime(true);
    }
}
