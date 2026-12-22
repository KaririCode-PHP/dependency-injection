<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Application;

use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\Discovery\Timer;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;

/** Declared with an attribute, and in need of what the application binds. */
#[Singleton]
final readonly class Reminder
{
    public function __construct(
        public Timer $timer,
        public LoggerInterface $logger,
        public CacheInterface $cache,
    ) {}
}
