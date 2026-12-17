<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

interface CacheInterface
{
    public function get(string $key): mixed;
}
