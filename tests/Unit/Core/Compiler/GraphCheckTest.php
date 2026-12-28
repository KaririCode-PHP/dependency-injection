<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Compiler;

use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\IncompleteGraphException;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\NullableDependencies;
use KaririCode\DependencyInjection\Tests\Fixture\Provider\DeferredMailProvider;
use KaririCode\DependencyInjection\Tests\Fixture\RedisCache;
use KaririCode\DependencyInjection\Tests\Fixture\RequiresDsn;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceA;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceB;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithInject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The graph a container is compiled from, checked before any code is generated (ADR-012). */
final class GraphCheckTest extends TestCase
{
    /** @return iterable<string, array{\Closure(Container): mixed, string, string}> */
    public static function incompleteGraphs(): iterable
    {
        yield 'a scalar without a value' => [
            static fn(Container $c) => $c->bind('mailer', RequiresDsn::class),
            'mailer',
            'nothing provides $dsn of ' . RequiresDsn::class,
        ];
        yield 'an interface that nothing binds' => [
            static fn(Container $c) => $c->bind(RedisCache::class),
            RedisCache::class,
            'nothing provides $logger of ' . RedisCache::class,
        ];
        yield 'an alias of nothing' => [
            static fn(Container $c) => $c->bind(LoggerInterface::class, 'logger.main'),
            'logger.main',
            "Cannot compile '" . LoggerInterface::class . "': it needs '",
        ];
        yield 'an #[Inject] id that nothing binds' => [
            static function (Container $c): void {
                $c->bind('cache.redis', MemoryCache::class);
                $c->bind(ServiceWithInject::class);
            },
            'app.name',
            "Cannot compile '" . ServiceWithInject::class . "': it needs '",
        ];
        yield 'a contextual binding to nothing' => [
            static function (Container $c): void {
                $c->bind(RedisCache::class);
                $c->when(RedisCache::class)->needs(LoggerInterface::class)->give('logger.cache');
            },
            'logger.cache',
            "Cannot compile '" . RedisCache::class . "': it needs '",
        ];
        yield 'what a lazy service needs' => [
            static function (Container $c): void {
                $c->lazy(ServiceWithInject::class);
                $c->instance('app.name', 'lab');
            },
            'cache.redis',
            "Cannot compile '" . ServiceWithInject::class . "': it needs '",
        ];
        yield 'what a decorator needs' => [
            static function (Container $c): void {
                $c->bind(LoggerInterface::class, FileLogger::class);
                $c->decorate(LoggerInterface::class, AuditLogger::class);
            },
            LoggerInterface::class,
            'nothing provides $cache of ' . AuditLogger::class,
        ];
        yield 'a binding, though the compiling container holds an instance' => [
            static function (Container $c): void {
                $c->bind(RequiresDsn::class);
                $c->instance(RequiresDsn::class, new RequiresDsn('sqlite::memory:'));
            },
            RequiresDsn::class,
            'nothing provides $dsn of ' . RequiresDsn::class,
        ];
        yield 'what a class without a binding needs' => [
            static fn(Container $c) => $c->bind(CacheInterface::class, RedisCache::class),
            CacheInterface::class,
            'nothing provides $logger of ' . RedisCache::class,
        ];
    }

    /** @param \Closure(Container): mixed $configure */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('incompleteGraphs')]
    public function anIncompleteGraphIsNotCompiled(\Closure $configure, string $id, string $reason): void
    {
        $container = new Container();
        $configure($container);

        try {
            new ContainerCompiler()->generate($container->freeze());
            self::fail('The graph must be refused.');
        } catch (IncompleteGraphException $exception) {
            self::assertSame(3134, $exception->getCode());
            self::assertSame($id, $exception->serviceId);
            self::assertStringContainsString($reason, $exception->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCycleIsNotCompiledAndIsReportedWhole(): void
    {
        $container = new Container();
        $container->bind('report', ServiceA::class);

        try {
            new ContainerCompiler()->generate($container->freeze());
            self::fail('The cycle must be refused.');
        } catch (CircularDependencyException $exception) {
            self::assertSame(['report', ServiceB::class, ServiceA::class, ServiceB::class], $exception->chain);
        }
    }

    /** @return iterable<string, array{\Closure(Container): mixed}> */
    public static function completeGraphs(): iterable
    {
        yield 'a cycle that a lazy service ends' => [static function (Container $c): void {
            $c->lazy(ServiceB::class);
            $c->singleton(ServiceA::class);
        }];
        yield 'nullable parameters that nothing provides' => [static fn(Container $c) => $c->bind(NullableDependencies::class)];
        yield 'a value given with instance()' => [static function (Container $c): void {
            $c->instance('app.name', 'lab');
            $c->bind('cache.redis', MemoryCache::class);
            $c->bind(ServiceWithInject::class);
        }];
        yield 'an instance of a class that cannot be built alone' => [static function (Container $c): void {
            $c->instance(RequiresDsn::class, new RequiresDsn('sqlite::memory:'));
            $c->when(NullableDependencies::class)->needs(MailerInterface::class)->give(RequiresDsn::class);
            $c->bind(NullableDependencies::class);
        }];
        yield 'a service of a deferred provider' => [static function (Container $c): void {
            $c->addProvider(new DeferredMailProvider());
            $c->bind('mail', MailerInterface::class);
        }];
        yield 'a factory, whose needs are its own' => [static function (Container $c): void {
            $c->bind(LoggerInterface::class, static fn(): FileLogger => throw new \LogicException('Not called.'));
            $c->bind(RedisCache::class);
        }];
        yield 'a contextual factory' => [static function (Container $c): void {
            $c->bind(RedisCache::class);
            $c->when(RedisCache::class)->needs(LoggerInterface::class)->give(static fn(): FileLogger => new FileLogger());
        }];
        yield 'the container itself' => [static function (Container $c): void {
            $c->bind('container', \KaririCode\Contract\DI\BindableContainer::class);
        }];
        yield 'one decorator, two services' => [static function (Container $c): void {
            $c->bind(LoggerInterface::class, FileLogger::class);
            $c->bind('second', FileLogger::class);
            $c->decorate(LoggerInterface::class, CachingLogger::class);
            $c->decorate('second', CachingLogger::class);
        }];
    }

    /** @param \Closure(Container): mixed $configure */
    #[Test]
    #[DataProvider('completeGraphs')]
    public function aCompleteGraphCompiles(\Closure $configure): void
    {
        $container = new Container();
        $configure($container);

        self::assertStringContainsString('implements CompiledBindings', new ContainerCompiler()->generate($container->freeze()));
    }
}
