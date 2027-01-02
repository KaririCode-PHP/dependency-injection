<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core;

use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Tests\Fixture\AbstractService;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\RedisCache;
use KaririCode\DependencyInjection\Tests\Fixture\RequestContext;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContainerRegistrationTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        $this->container = new Container();
    }

    #[Test]
    public function duplicateRegistrationIsRejected(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);

        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3100);

        $this->container->bind(LoggerInterface::class, CustomLogger::class);
    }

    #[Test]
    public function idWithoutConcreteMustBeInstantiable(): void
    {
        $cases = [
            LoggerInterface::class => 3103,
            AbstractService::class => 3103,
            'not.a.class' => 3101,
        ];

        foreach ($cases as $id => $code) {
            try {
                $this->container->bind($id);
                self::fail("{$id} must be rejected.");
            } catch (BindingException $exception) {
                self::assertSame($code, $exception->getCode(), $id);
            }
        }
    }

    #[Test]
    public function replaceKeepsScopeAndDropsTheCachedInstance(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $before = $this->container->get(LoggerInterface::class);

        $this->container->replace(LoggerInterface::class, CustomLogger::class);
        $after = $this->container->get(LoggerInterface::class);

        self::assertNotSame($before, $after);
        self::assertInstanceOf(CustomLogger::class, $after);
        self::assertSame($after, $this->container->get(LoggerInterface::class));
    }

    #[Test]
    public function replaceDropsScopedInstances(): void
    {
        $this->container->scoped(LoggerInterface::class, FileLogger::class);
        $this->container->beginScope('request');
        $this->container->get(LoggerInterface::class);

        $this->container->replace(LoggerInterface::class, CustomLogger::class);

        self::assertInstanceOf(CustomLogger::class, $this->container->get(LoggerInterface::class));
    }

    #[Test]
    public function replaceOfUnknownIdCreatesATransientBinding(): void
    {
        $this->container->replace('fresh', SimpleService::class);

        self::assertNotSame($this->container->get('fresh'), $this->container->get('fresh'));
    }

    #[Test]
    public function tagsAccumulate(): void
    {
        $this->container->singleton('svc', FileLogger::class);
        $this->container->tag('svc', 'one');
        $this->container->tag('svc', 'two', 'one');

        self::assertSame(['one', 'two'], $this->container->bindings->find('svc')?->tags);
    }

    #[Test]
    public function aServiceKeepsItsPlaceInATagWhenItIsReplacedOrTaggedAgain(): void
    {
        foreach (['one', 'two', 'three'] as $id) {
            $this->container->singleton($id, FileLogger::class);
            $this->container->tag($id, 'group');
        }

        $this->container->replace('one', CustomLogger::class);
        $this->container->tag('two', 'other');

        self::assertSame(['one', 'two', 'three'], $this->container->bindings->tagged('group'));
        self::assertInstanceOf(CustomLogger::class, $this->container->tagged('group')[0]);
    }

    #[Test]
    public function taggingAnUnboundIdIsRejected(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3107);
        $this->expectExceptionMessage("Cannot tag 'unknown': no binding is registered for it.");

        $this->container->tag('unknown', 'group');
    }

    #[Test]
    public function lazyAcceptsOnlyUserDefinedInstantiableClasses(): void
    {
        foreach (['not-a-class', LoggerInterface::class, AbstractService::class, \ArrayObject::class] as $concrete) {
            try {
                $this->container->lazy('lazy.' . md5($concrete), $concrete);
                self::fail("{$concrete} must be rejected.");
            } catch (BindingException $exception) {
                self::assertSame(3101, $exception->getCode());
            }
        }
    }

    #[Test]
    public function lazyScopedBindingGetsAScopeName(): void
    {
        $this->container->lazy(RequestContext::class, scope: Scope::Scoped, scopeName: 'job');

        self::assertSame('job', $this->container->bindings->find(RequestContext::class)?->scopeName);
    }

    #[Test]
    public function freezeSealsTheGraphButNotRuntimeValues(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $source = $this->container->freeze();

        self::assertSame($this->container->bindings, $source->bindings);
        self::assertTrue($source->bindings->isFrozen());
        self::assertTrue($source->contextual->isFrozen());
        self::assertTrue($source->decorators->isFrozen());

        $writes = [
            fn() => $this->container->bind('late', SimpleService::class),
            fn() => $this->container->when(RedisCache::class)->needs(LoggerInterface::class)->give(CustomLogger::class),
            fn() => $this->container->decorate(LoggerInterface::class, CachingLogger::class),
        ];

        foreach ($writes as $write) {
            try {
                $write();
                self::fail('Graph writes after freeze() must throw.');
            } catch (BindingException $exception) {
                self::assertSame(3102, $exception->getCode());
            }
        }

        $this->container->instance('runtime.object', new SimpleService());
        $this->container->instance('runtime.value', 42);

        self::assertSame(42, $this->container->get('runtime.value'));
        self::assertInstanceOf(SimpleService::class, $this->container->get('runtime.object'));
    }
}
