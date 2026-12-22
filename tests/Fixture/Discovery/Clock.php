<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Discovery;

interface Clock
{
    public function now(): int;
}
