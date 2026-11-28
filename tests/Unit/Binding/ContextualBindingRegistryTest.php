<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Binding;

use KaririCode\DependencyInjection\Binding\ContextualBindingBuilder;
use KaririCode\DependencyInjection\Binding\ContextualBindingRegistry;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Tests\Fixtures\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\RedisCache;
use PHPUnit\Framework\TestCase;

final class ContextualBindingRegistryTest extends TestCase
{
    public function testStoresPairsPerConsumer(): void
    {
        $registry = new ContextualBindingRegistry();
        new ContextualBindingBuilder($registry)->when(RedisCache::class)->needs(LoggerInterface::class)->give(CustomLogger::class);

        self::assertTrue($registry->has(RedisCache::class, LoggerInterface::class));
        self::assertSame(CustomLogger::class, $registry->find(RedisCache::class, LoggerInterface::class));
        self::assertNull($registry->find('Other', LoggerInterface::class));
        self::assertSame([RedisCache::class => [LoggerInterface::class => CustomLogger::class]], $registry->all());
    }

    public function testIncompleteChainIsRejected(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3104);

        new ContextualBindingBuilder(new ContextualBindingRegistry())->needs(LoggerInterface::class)->give(CustomLogger::class);
    }

    public function testFreezeBlocksWrites(): void
    {
        $registry = new ContextualBindingRegistry();
        $registry->freeze();

        self::assertTrue($registry->isFrozen());
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3102);

        $registry->set(RedisCache::class, LoggerInterface::class, CustomLogger::class);
    }
}
