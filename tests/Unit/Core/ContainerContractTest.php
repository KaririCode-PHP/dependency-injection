<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\RequestContext;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixture\StaticFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The container as kariricode/contract 2.11 providers use it: typed against
 * BindableContainer, with the contract's parameter names.
 */
final class ContainerContractTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        $this->container = new Container();
    }

    #[Test]
    public function implementsTheContractAndPsr11AndRegistersItself(): void
    {
        self::assertInstanceOf(BindableContainer::class, $this->container);
        self::assertInstanceOf(ContainerInterface::class, $this->container);
        self::assertSame($this->container, $this->container->get(BindableContainer::class));
    }

    #[Test]
    public function providerStyleBindingsWithTheContractParameterNames(): void
    {
        $provider = static function (BindableContainer $container): void {
            $container->bind(abstract: LoggerInterface::class, concrete: FileLogger::class, singleton: true);
            $container->bind(CacheInterface::class, static fn(BindableContainer $c): MemoryCache => new MemoryCache());
            $container->instance('rate_limits.api', 600);
        };
        $provider($this->container);

        self::assertSame($this->container->get(LoggerInterface::class), $this->container->get(LoggerInterface::class));
        self::assertNotSame($this->container->get(CacheInterface::class), $this->container->get(CacheInterface::class));
        self::assertSame(600, $this->container->get('rate_limits.api'));
    }

    #[Test]
    public function nullConcreteBuildsTheAbstractItself(): void
    {
        $this->container->bind(SimpleService::class, null, singleton: true);

        self::assertInstanceOf(SimpleService::class, $this->container->get(SimpleService::class));
    }

    #[Test]
    public function instanceAcceptsAnyValueIncludingNull(): void
    {
        $this->container->instance('feature.flag', null);
        $this->container->instance('limits', ['rps' => 10]);

        self::assertTrue($this->container->has('feature.flag'));
        self::assertNull($this->container->get('feature.flag'));
        self::assertSame(['rps' => 10], $this->container->get('limits'));
    }

    #[Test]
    public function instanceReplacesCachedSingletonsAndScopedInstances(): void
    {
        $this->container->bind(LoggerInterface::class, FileLogger::class, singleton: true);
        $this->container->scoped(RequestContext::class);
        $this->container->beginScope('request');
        $this->container->get(LoggerInterface::class);
        $this->container->get(RequestContext::class);

        $logger = new FileLogger();
        $context = new RequestContext();
        $this->container->instance(LoggerInterface::class, $logger);
        $this->container->instance(RequestContext::class, $context);

        self::assertSame($logger, $this->container->get(LoggerInterface::class));
        self::assertSame($context, $this->container->get(RequestContext::class));
        self::assertFalse($this->container->scopes->has('request', RequestContext::class));
    }

    #[Test]
    public function everyCallableFormIsAFactoryReceivingTheContainer(): void
    {
        $factory = new StaticFactory();
        $this->container->bind('from.static', StaticFactory::class . '::logger');
        $this->container->bind('from.array', [$factory, 'cache']);
        $this->container->bind('from.invokable', $factory);

        $logger = $this->container->get('from.static');
        self::assertInstanceOf(FileLogger::class, $logger);
        self::assertSame([Container::class], $logger->logs);
        self::assertInstanceOf(MemoryCache::class, $this->container->get('from.array'));
        self::assertInstanceOf(SimpleService::class, $this->container->get('from.invokable'));
    }

    #[Test]
    public function aPlainStringIsAnAliasEvenWhenAFunctionHasThatName(): void
    {
        $this->container->instance('strtoupper', 'value of the strtoupper id');
        $this->container->bind('upper', 'strtoupper');

        self::assertSame('value of the strtoupper id', $this->container->get('upper'));
    }

    #[Test]
    public function aNonCallableStaticMethodStringIsRejected(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);
        $this->expectExceptionMessage('is not a callable static method');

        $this->container->bind('broken', StaticFactory::class . '::missing');
    }

    #[Test]
    public function unknownIdIsNotFoundThroughTheContract(): void
    {
        $container = $this->container;

        $this->expectException(NotFoundException::class);
        $this->expectExceptionCode(3110);

        $container->get('never.bound');
    }
}
