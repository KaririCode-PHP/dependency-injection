<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

use KaririCode\Contract\DI\BindableContainer;

/** Factories in every callable form the contract allows. */
final class StaticFactory
{
    public static function logger(BindableContainer $container): FileLogger
    {
        $logger = new FileLogger();
        $logger->log($container::class);

        return $logger;
    }

    public function cache(BindableContainer $container): MemoryCache
    {
        return new MemoryCache();
    }

    public function __invoke(BindableContainer $container): SimpleService
    {
        return new SimpleService();
    }
}
