<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Binding;

use KaririCode\DependencyInjection\Core\Binding\ContextualBindingBuilder;
use KaririCode\DependencyInjection\Core\Binding\ContextualBindingRegistry;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\RedisCache;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContextualBindingRegistryTest extends TestCase
{
    #[Test]
    public function storesPairsPerConsumer(): void
    {
        $registry = new ContextualBindingRegistry();
        new ContextualBindingBuilder($registry)->when(RedisCache::class)->needs(LoggerInterface::class)->give(CustomLogger::class);

        self::assertTrue($registry->has(RedisCache::class, LoggerInterface::class));
        self::assertSame(CustomLogger::class, $registry->find(RedisCache::class, LoggerInterface::class));
        self::assertNull($registry->find('Other', LoggerInterface::class));
        self::assertSame([RedisCache::class => [LoggerInterface::class => CustomLogger::class]], $registry->all());
    }

    #[Test]
    public function incompleteChainIsRejected(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3104);

        new ContextualBindingBuilder(new ContextualBindingRegistry())->needs(LoggerInterface::class)->give(CustomLogger::class);
    }

    #[Test]
    public function freezeBlocksWrites(): void
    {
        $registry = new ContextualBindingRegistry();
        $registry->freeze();

        self::assertTrue($registry->isFrozen());
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3102);
        $this->expectExceptionMessage(\sprintf("Cannot register '%s → %s': the container is frozen.", RedisCache::class, LoggerInterface::class));

        $registry->set(RedisCache::class, LoggerInterface::class, CustomLogger::class);
    }
}
