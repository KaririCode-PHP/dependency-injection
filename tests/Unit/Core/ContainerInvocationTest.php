<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core;

use KaririCode\DependencyInjection\Attribute\Inject;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Tests\Fixtures\AbstractService;
use KaririCode\DependencyInjection\Tests\Fixtures\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixtures\PrivateConstructorService;
use KaririCode\DependencyInjection\Tests\Fixtures\ServiceWithDefaults;
use KaririCode\DependencyInjection\Tests\Fixtures\SmtpMailer;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\TestCase;

final class ContainerInvocationTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        $this->container = new Container();
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
    }

    public function testMakeBuildsANewInstanceWithOverrides(): void
    {
        $this->container->singleton(ServiceWithDefaults::class);
        $cached = Resolve::typed($this->container, ServiceWithDefaults::class);

        $made = $this->container->make(ServiceWithDefaults::class, ['retries' => 10]);
        self::assertInstanceOf(ServiceWithDefaults::class, $made);

        self::assertNotSame($cached, $made);
        self::assertSame(10, $made->retries);
        self::assertSame(3, $cached->retries);
    }

    public function testMakeFollowsAliasesAndAppliesDecorators(): void
    {
        $this->container->bind(CacheInterface::class, MemoryCache::class);
        $this->container->bind(MailerInterface::class, SmtpMailer::class);
        $this->container->bind('mailer', MailerInterface::class);
        $this->container->decorate(FileLogger::class, CachingLogger::class);

        self::assertInstanceOf(SmtpMailer::class, $this->container->make('mailer'));
        self::assertInstanceOf(CachingLogger::class, $this->container->make(FileLogger::class));
    }

    public function testMakeRejectsFactoryBindings(): void
    {
        $this->container->bind('factory', static fn(): FileLogger => new FileLogger());

        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);

        $this->container->make('factory');
    }

    public function testCallResolvesServicesDefaultsAndOverrides(): void
    {
        $result = $this->container->call(
            static fn(LoggerInterface $logger, string $message, string $suffix = '!'): string => $logger::class . ':' . $message . $suffix,
            ['message' => 'hi'],
        );

        self::assertSame(FileLogger::class . ':hi!', $result);
    }

    public function testCallHonoursInjectAttribute(): void
    {
        $this->container->instance('app.name', 'KaririCode');

        self::assertSame('KaririCode', $this->container->call(
            static fn(#[Inject('app.name')] string $name): string => $name,
        ));
    }

    public function testCallSpreadsVariadicOverrides(): void
    {
        self::assertSame('a,b', $this->container->call(
            static fn(string ...$parts): string => implode(',', $parts),
            ['parts' => ['a', 'b']],
        ));
    }

    public function testCallAcceptsEveryCallableForm(): void
    {
        $logger = new FileLogger();
        $this->container->call($logger->log(...), ['message' => 'from array callable']);

        self::assertSame(['from array callable'], $logger->logs);
        self::assertInstanceOf(
            PrivateConstructorService::class,
            $this->container->call(PrivateConstructorService::class . '::create'),
        );
    }

    public function testMakeDetectsAliasCycles(): void
    {
        $this->container->bind('first', 'second');
        $this->container->bind('second', 'first');

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('first → second → first');

        $this->container->make('first');
    }

    public function testCallUsesTheClosureScopeForContextualBindings(): void
    {
        $this->container->when(self::class)->needs(LoggerInterface::class)->give(CustomLogger::class);

        self::assertInstanceOf(CustomLogger::class, $this->container->call(static fn(LoggerInterface $logger): LoggerInterface => $logger));
    }

    public function testCallAcceptsFunctionsWithoutAClassScope(): void
    {
        self::assertSame('abab', $this->container->call('str_repeat', ['string' => 'ab', 'times' => 2]));
    }

    public function testMakeRejectsUnknownAndAbstractTargets(): void
    {
        foreach (['unknown.service' => 3110, AbstractService::class => 3114] as $id => $code) {
            try {
                $this->container->make($id);
                self::fail("{$id} must be rejected.");
            } catch (NotFoundException $exception) {
                self::assertSame($code, $exception->getCode());
            }
        }
    }
}
