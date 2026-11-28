<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Event\ResolutionFailed;
use KaririCode\DependencyInjection\Event\ServiceResolved;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Tests\Fixtures\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixtures\NotificationService;
use KaririCode\DependencyInjection\Tests\Fixtures\RecordingDispatcher;
use KaririCode\DependencyInjection\Tests\Fixtures\SmtpMailer;
use PHPUnit\Framework\TestCase;

/**
 * ARFA 1.3 P5: builds and failures are reported through PSR-14 (ADR-006).
 */
final class ContainerEventsTest extends TestCase
{
    private RecordingDispatcher $events;
    private Container $container;

    protected function setUp(): void
    {
        $this->events = new RecordingDispatcher();
        $this->container = new Container($this->events);
        $this->container->bind(LoggerInterface::class, FileLogger::class, singleton: true);
        $this->container->bind(CacheInterface::class, MemoryCache::class);
    }

    public function testEveryBuildIsReportedWithItsDuration(): void
    {
        $this->container->get(SmtpMailer::class);

        $resolved = array_map(
            static fn(object $e): string => $e instanceof ServiceResolved ? $e->id : '?',
            $this->events->events,
        );

        self::assertSame([LoggerInterface::class, CacheInterface::class, SmtpMailer::class], $resolved);

        foreach ($this->events->events as $event) {
            self::assertInstanceOf(ServiceResolved::class, $event);
            self::assertGreaterThanOrEqual(0, $event->nanoseconds);
            self::assertLessThan(10_000_000_000, $event->nanoseconds, 'a build measured against the wrong origin');
        }
    }

    public function testCachedSingletonsAreNotReportedAgain(): void
    {
        $this->container->get(LoggerInterface::class);
        $this->container->get(LoggerInterface::class);

        self::assertCount(1, $this->events->events);
    }

    public function testANestedFailureIsReportedOnceForTheRequestedId(): void
    {
        try {
            $this->container->get(NotificationService::class);
            self::fail('Expected a ContainerException.');
        } catch (ContainerException) {
        }

        $failures = array_values(array_filter($this->events->events, static fn(object $e): bool => $e instanceof ResolutionFailed));

        self::assertCount(1, $failures);
        self::assertInstanceOf(ResolutionFailed::class, $failures[0]);
        self::assertSame(NotificationService::class, $failures[0]->id);
        self::assertSame(3115, $failures[0]->code);
        self::assertSame(ContainerException::class, $failures[0]->exception);
    }

    public function testFailuresAfterSuccessfulCallsAreStillReported(): void
    {
        $this->container->get(LoggerInterface::class);

        try {
            $this->container->get('missing');
        } catch (NotFoundException) {
        }

        self::assertCount(1, array_filter($this->events->events, static fn(object $e): bool => $e instanceof ResolutionFailed));
    }

    public function testAnUnknownIdIsReportedAsNotFound(): void
    {
        try {
            $this->container->get('missing');
            self::fail('Expected a NotFoundException.');
        } catch (NotFoundException) {
        }

        self::assertEquals([new ResolutionFailed('missing', 3110, NotFoundException::class)], $this->events->events);
    }

    public function testWithoutADispatcherNothingIsMeasured(): void
    {
        $container = new Container();
        $container->bind(LoggerInterface::class, FileLogger::class);

        self::assertInstanceOf(FileLogger::class, $container->get(LoggerInterface::class));
        self::assertSame([], $this->events->events);
    }
}
