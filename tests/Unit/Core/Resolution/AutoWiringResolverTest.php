<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Resolution;

use KaririCode\DependencyInjection\Core\Binding\ContextualBindingRegistry;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Core\Resolution\AutoWiringResolver;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Tests\Fixture\AbstractService;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\NullableDependencies;
use KaririCode\DependencyInjection\Tests\Fixture\RedisCache;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithDefaults;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AutoWiringResolverTest extends TestCase
{
    private ContextualBindingRegistry $contextual;
    private AutoWiringResolver $resolver;
    private Container $container;

    protected function setUp(): void
    {
        $this->contextual = new ContextualBindingRegistry();
        $this->resolver = new AutoWiringResolver($this->contextual);
        $this->container = new Container();
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
    }

    #[Test]
    public function classWithoutConstructorNeedsNoArguments(): void
    {
        self::assertSame([], $this->resolver->resolveParameters(SimpleService::class, $this->container));
    }

    #[Test]
    public function resolvesServicesDefaultsAndNullables(): void
    {
        $arguments = $this->resolver->resolveParameters(ServiceWithDefaults::class, $this->container);

        self::assertInstanceOf(FileLogger::class, $arguments[0]);
        self::assertSame([3, null], [$arguments[1], $arguments[2]]);
    }

    #[Test]
    public function overridesWinByParameterName(): void
    {
        $arguments = $this->resolver->resolveParameters(ServiceWithDefaults::class, $this->container, ['retries' => 7]);

        self::assertSame(7, $arguments[1]);
    }

    #[Test]
    public function contextualClassAndClosureBindings(): void
    {
        $this->contextual->set(RedisCache::class, LoggerInterface::class, CustomLogger::class);
        self::assertInstanceOf(CustomLogger::class, $this->resolver->resolveParameters(RedisCache::class, $this->container)[0]);

        $logger = new FileLogger();
        $this->contextual->set(RedisCache::class, LoggerInterface::class, static fn(): FileLogger => $logger);
        self::assertSame($logger, $this->resolver->resolveParameters(RedisCache::class, $this->container)[0]);
    }

    #[Test]
    public function nonInstantiableClassIsReported(): void
    {
        $this->expectException(NotFoundException::class);
        $this->expectExceptionCode(3114);

        $this->resolver->constructorPlan(AbstractService::class);
    }

    #[Test]
    public function constructorPlanIsComputedOnce(): void
    {
        $plan = $this->resolver->constructorPlan(ServiceWithDefaults::class);

        self::assertSame($plan[0], $this->resolver->constructorPlan(ServiceWithDefaults::class)[0]);
        self::assertSame(LoggerInterface::class, $plan[0]->classType);
        self::assertTrue($plan[1]->optional);
        self::assertTrue($plan[2]->nullable);
    }

    #[Test]
    public function classLevelGuardDetectsRepeatsAndIsLifo(): void
    {
        $this->resolver->beginResolving('A');
        $this->resolver->beginResolving('B');
        $this->resolver->endResolving('B');
        $this->resolver->beginResolving('B');

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('A → B → A');

        $this->resolver->beginResolving('A');
    }

    #[Test]
    public function planForUnknownClassIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->expectExceptionCode(3110);

        new AutoWiringResolver(new ContextualBindingRegistry())->constructorPlan('Unknown\\Missing');
    }

    #[Test]
    public function nullableParametersWithoutDefaultResolveToNull(): void
    {
        $arguments = new AutoWiringResolver(new ContextualBindingRegistry())
            ->resolveParameters(NullableDependencies::class, new Container());

        self::assertNull($arguments[0]);
        self::assertNull($arguments[1]);
        self::assertInstanceOf(SimpleService::class, $arguments[2]);
    }
}
