<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

final class ExplodingService
{
    public function __construct()
    {
        throw new \LogicException('constructor failure');
    }
}
