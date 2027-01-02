<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\ScopeException;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\Provider\CountingProvider;
use KaririCode\DependencyInjection\Tests\Fixture\Provider\DeferredMailProvider;
use KaririCode\DependencyInjection\Tests\Fixture\ReadonlyReport;
use KaririCode\DependencyInjection\Tests\Fixture\RequestContext;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;
use KaririCode\DependencyInjection\Tests\Fixture\TimestampLogger;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContainerLifecycleTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        $this->container = new Container();
    }

    // ── Scopes ───────────────────────────────────────────────────────────

    #[Test]
    public function scopedInstanceLivesUntilTheScopeEnds(): void
    {
        $this->container->scoped(RequestContext::class);

        $this->container->beginScope('request');
        $first = $this->container->get(RequestContext::class);
        self::assertSame($first, $this->container->get(RequestContext::class));
        $this->container->endScope('request');

        $this->container->beginScope('request');
        self::assertNotSame($first, $this->container->get(RequestContext::class));
        $this->container->endScope('request');
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function resolvingOutsideTheScopeFails(): void
    {
        $this->container->scoped(RequestContext::class, scope: 'tenant');

        $this->expectException(ScopeException::class);
        $this->expectExceptionCode(3120);

        $this->container->get(RequestContext::class);
    }

    // ── Lazy ghosts ──────────────────────────────────────────────────────

    #[Test]
    public function lazyDefersConstructionAndDependencies(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->container->lazy(ReadonlyReport::class);

        $report = Resolve::typed($this->container, ReadonlyReport::class);

        self::assertTrue(new \ReflectionClass($report)->isUninitializedLazyObject($report));
        self::assertArrayNotHasKey(LoggerInterface::class, $this->container->singletons);
        self::assertSame($this->container->get(LoggerInterface::class), $report->logger);
        self::assertSame($report, $this->container->get(ReadonlyReport::class));
    }

    #[Test]
    public function lazyBindingUnderAnIdOfItsOwn(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->container->lazy('report', ReadonlyReport::class);

        $report = Resolve::typed($this->container, ReadonlyReport::class, 'report');

        self::assertInstanceOf(FileLogger::class, $report->logger);
    }

    #[Test]
    public function decoratorsWithTheDefaultPriorityAreOrderedBetweenLowerAndHigher(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->container->bind(CacheInterface::class, MemoryCache::class);
        $this->container->decorate(LoggerInterface::class, TimestampLogger::class, 1);
        $this->container->decorate(LoggerInterface::class, CachingLogger::class);
        $this->container->decorate(LoggerInterface::class, AuditLogger::class, -1);

        $outer = Resolve::typed($this->container, TimestampLogger::class, LoggerInterface::class);
        $middle = $outer->inner;
        self::assertInstanceOf(CachingLogger::class, $middle);
        self::assertInstanceOf(AuditLogger::class, $middle->inner);
    }

    #[Test]
    public function lazyClassWithoutConstructorInitialises(): void
    {
        $this->container->lazy(SimpleService::class);

        self::assertSame('simple', Resolve::typed($this->container, SimpleService::class)->name);
    }

    // ── Decorators ───────────────────────────────────────────────────────

    #[Test]
    public function decoratorsWrapInPriorityOrderAndAutowireExtraDependencies(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->container->bind(CacheInterface::class, MemoryCache::class);
        $this->container->decorate(LoggerInterface::class, TimestampLogger::class, 20);
        $this->container->decorate(LoggerInterface::class, AuditLogger::class, 10);

        $logger = $this->container->get(LoggerInterface::class);

        self::assertInstanceOf(TimestampLogger::class, $logger);
        self::assertInstanceOf(AuditLogger::class, $logger->inner);
        self::assertInstanceOf(FileLogger::class, $logger->inner->inner);
        self::assertInstanceOf(MemoryCache::class, $logger->inner->cache);
        self::assertSame($logger, $this->container->get(LoggerInterface::class));
    }

    #[Test]
    public function decoratorsApplyToAutowiredClasses(): void
    {
        $this->container->decorate(FileLogger::class, CachingLogger::class);

        self::assertInstanceOf(CachingLogger::class, $this->container->get(FileLogger::class));
    }

    // ── Providers ────────────────────────────────────────────────────────

    #[Test]
    public function eagerProvidersRegisterImmediatelyAndBootOnce(): void
    {
        $provider = new CountingProvider();
        $this->container->addProvider($provider);

        self::assertSame(1, $provider->registered);
        self::assertSame(0, $provider->booted);

        $this->container->boot();
        $this->container->boot();

        self::assertSame(1, $provider->booted);
    }

    #[Test]
    public function providerAddedAfterBootIsBootedImmediately(): void
    {
        $this->container->boot();
        $provider = new CountingProvider();
        $this->container->addProvider($provider);

        self::assertSame(1, $provider->booted);
    }

    #[Test]
    public function instancesOfTheSameProviderClassAreIndependent(): void
    {
        $first = new CountingProvider();
        $second = new CountingProvider();
        $this->container->addProvider($first);
        $this->container->addProvider($second);
        $this->container->boot();

        self::assertSame([1, 1], [$first->booted, $second->booted]);
    }

    #[Test]
    public function deferredProviderLoadsOnceOnFirstRequest(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->container->singleton(CacheInterface::class, MemoryCache::class);
        $provider = new DeferredMailProvider();
        $this->container->addProvider($provider);
        $this->container->boot();

        self::assertTrue($this->container->has(MailerInterface::class));
        self::assertSame(0, $provider->registered);

        self::assertInstanceOf(SmtpMailer::class, $this->container->get(MailerInterface::class));
        self::assertInstanceOf(SmtpMailer::class, $this->container->get('mailer.alias'));
        self::assertSame([1, 1], [$provider->registered, $provider->booted]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCycleThroughADeferredProviderNamesItsServiceOnce(): void
    {
        $this->container->bind(LoggerInterface::class, MailerInterface::class);
        $this->container->addProvider(new DeferredMailProvider());

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage(implode(' → ', [LoggerInterface::class, MailerInterface::class, LoggerInterface::class]));

        $this->container->get(LoggerInterface::class);
    }

    #[Test]
    public function anInstanceComesBeforeADeferredProvider(): void
    {
        $provider = new DeferredMailProvider();
        $mailer = new SmtpMailer(new FileLogger(), new MemoryCache());
        $this->container->addProvider($provider);
        $this->container->instance(MailerInterface::class, $mailer);

        self::assertSame($mailer, $this->container->get(MailerInterface::class));
        self::assertSame(0, $provider->registered);
    }
}
