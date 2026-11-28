<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

interface CacheInterface
{
    public function get(string $key): mixed;
}
