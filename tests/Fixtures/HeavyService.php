<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

use KaririCode\DependencyInjection\Attribute\Lazy;
use KaririCode\DependencyInjection\Attribute\Singleton;

#[Singleton]
#[Lazy]
final class HeavyService
{
    public static int $instanceCount = 0;

    public function __construct()
    {
        ++self::$instanceCount;
    }

    public function compute(): string
    {
        return 'computed';
    }
}
