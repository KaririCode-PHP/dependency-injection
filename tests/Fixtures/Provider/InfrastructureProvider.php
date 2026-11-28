<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DependencyInjection\Provider\AbstractServiceProvider;
use KaririCode\DependencyInjection\Tests\Fixtures\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\MemoryCache;

final class InfrastructureProvider extends AbstractServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(LoggerInterface::class, FileLogger::class, singleton: true);
        $container->bind(CacheInterface::class, MemoryCache::class, singleton: true);
    }
}
