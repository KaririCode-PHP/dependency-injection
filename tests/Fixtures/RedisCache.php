<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class RedisCache implements CacheInterface
{
    public function __construct(
        public LoggerInterface $logger,
    ) {}

    public function get(string $key): mixed
    {
        return null;
    }
}
