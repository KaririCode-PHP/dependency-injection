<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DependencyInjection\Provider\AbstractServiceProvider;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;

final class InfrastructureProvider extends AbstractServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(LoggerInterface::class, FileLogger::class, singleton: true);
        $container->bind(CacheInterface::class, MemoryCache::class, singleton: true);
    }
}
