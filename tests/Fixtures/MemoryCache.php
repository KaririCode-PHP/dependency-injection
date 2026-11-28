<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final class MemoryCache implements CacheInterface
{
    public function get(string $key): mixed
    {
        return 'memory';
    }
}
