<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

final readonly class ServiceWithDefaults
{
    public function __construct(
        public LoggerInterface $logger,
        public int $retries = 3,
        public ?CacheInterface $cache = null,
    ) {}
}
