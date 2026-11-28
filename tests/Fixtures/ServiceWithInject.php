<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

use KaririCode\DependencyInjection\Attribute\Inject;

final readonly class ServiceWithInject
{
    public function __construct(
        #[Inject('cache.redis')]
        public CacheInterface $cache,
        #[Inject('app.name')]
        public string $appName,
    ) {}
}
