<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Binding;

use KaririCode\DependencyInjection\Core\Binding\DecoratorRegistry;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Tests\Fixture\AbstractService;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixture\TimestampLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DecoratorRegistryTest extends TestCase
{
    #[Test]
    public function chainIsSortedByAscendingPriorityWithStableTies(): void
    {
        $registry = new DecoratorRegistry();
        $registry->register(LoggerInterface::class, TimestampLogger::class, 20);
        $registry->register(LoggerInterface::class, CachingLogger::class, 10);
        $registry->register(LoggerInterface::class, AuditLogger::class, 10);

        $classes = array_column($registry->chainFor(LoggerInterface::class), 'class');

        self::assertSame([CachingLogger::class, AuditLogger::class, TimestampLogger::class], $classes);
        self::assertTrue($registry->has(LoggerInterface::class));
        self::assertSame([], $registry->chainFor('none'));
    }

    #[Test]
    public function recordsTheInnerParameterName(): void
    {
        $registry = new DecoratorRegistry();
        $registry->register(LoggerInterface::class, CachingLogger::class);

        self::assertSame('inner', $registry->chainFor(LoggerInterface::class)[0]['parameter']);
    }

    #[Test]
    public function rejectsInvalidDecorators(): void
    {
        foreach (['Missing\\Decorator', AbstractService::class, SimpleService::class] as $candidate) {
            try {
                new DecoratorRegistry()->register(LoggerInterface::class, $candidate);
                self::fail("{$candidate} must be rejected.");
            } catch (BindingException $exception) {
                self::assertSame(3106, $exception->getCode());
            }
        }
    }

    #[Test]
    public function freezeBlocksRegistration(): void
    {
        $registry = new DecoratorRegistry();
        $registry->freeze();

        self::assertTrue($registry->isFrozen());
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3102);
        $this->expectExceptionMessage(\sprintf("Cannot register 'decorator %s of %s': the container is frozen.", CachingLogger::class, LoggerInterface::class));

        $registry->register(LoggerInterface::class, CachingLogger::class);
    }
}
