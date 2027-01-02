<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\CaptiveDependencyException;
use KaririCode\DependencyInjection\Exception\DiCode;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\NullableDependencies;
use KaririCode\DependencyInjection\Tests\Fixture\Provider\DeferredMailProvider;
use KaririCode\DependencyInjection\Tests\Fixture\ReadonlyReport;
use KaririCode\DependencyInjection\Tests\Fixture\RedisCache;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\After;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Hook;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Hooked;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\LateGraph;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Locator;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithObjectDefault;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Support\Compile;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What belongs to a request must not live on in a service that all of them
 * share. The container refuses to be the one who puts it there, compiled or
 * not (ADR-012).
 */
final class CaptiveDependencyTest extends TestCase
{
    /** @return iterable<string, array{\Closure(Container): mixed, non-empty-list<string>}> */
    public static function captives(): iterable
    {
        yield 'an argument' => [static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->singleton(CacheInterface::class, RedisCache::class);
        }, [CacheInterface::class, LoggerInterface::class]];
        yield 'what a factory makes for the scope' => [static function (Container $c): void {
            $c->scoped(LoggerInterface::class, static fn(): FileLogger => new FileLogger());
            $c->singleton(CacheInterface::class, RedisCache::class);
        }, [CacheInterface::class, LoggerInterface::class]];
        yield 'an argument of a service that is not shared' => [static function (Container $c): void {
            $c->scoped('request.log', FileLogger::class);
            $c->bind(LoggerInterface::class, CachingLogger::class);
            $c->when(CachingLogger::class)->needs(LoggerInterface::class)->give('request.log');
            $c->singleton(CacheInterface::class, RedisCache::class);
        }, [CacheInterface::class, LoggerInterface::class, 'request.log']];
        yield 'an argument of a class without a binding' => [static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->bind(Hook::class, static fn(): Hook => new Hook(static fn(): null => null));
            $c->singleton(LateGraph::class);
        }, [LateGraph::class, After::class, LoggerInterface::class]];
        yield 'what an alias stands for' => [static function (Container $c): void {
            $c->scoped('request.log', FileLogger::class);
            $c->bind(LoggerInterface::class, 'request.log');
            $c->singleton(CacheInterface::class, RedisCache::class);
        }, [CacheInterface::class, LoggerInterface::class, 'request.log']];
        yield 'what a shared alias stands for' => [static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->singleton('log', LoggerInterface::class);
        }, ['log', LoggerInterface::class]];
        yield 'an argument of a decorator' => [static function (Container $c): void {
            $c->scoped(CacheInterface::class, MemoryCache::class);
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->decorate(LoggerInterface::class, AuditLogger::class);
        }, [LoggerInterface::class, CacheInterface::class]];
        yield 'what a decorated service that is not shared needs' => [static function (Container $c): void {
            $c->scoped(CacheInterface::class, MemoryCache::class);
            $c->bind(LoggerInterface::class, FileLogger::class);
            $c->decorate(LoggerInterface::class, AuditLogger::class);
            $c->singleton(ReadonlyReport::class);
        }, [ReadonlyReport::class, LoggerInterface::class, CacheInterface::class]];
        yield 'the nearest of two shared services' => [static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->singleton(CacheInterface::class, RedisCache::class);
            $c->singleton('cache', CacheInterface::class);
        }, [CacheInterface::class, LoggerInterface::class]];
    }

    /**
     * @param \Closure(Container): mixed $configure
     * @param non-empty-list<string>     $chain
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('captives')]
    public function aSharedServiceIsNotBuiltWithOneOfAScope(\Closure $configure, array $chain): void
    {
        $container = new Container();
        $configure($container);
        $container->beginScope('request');

        self::refused($chain, static fn(): mixed => $container->get($chain[0]));
    }

    /**
     * @param \Closure(Container): mixed $configure
     * @param non-empty-list<string>     $chain
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('captives')]
    public function aSharedServiceIsNotCompiledWithOneOfAScope(\Closure $configure, array $chain): void
    {
        self::refused($chain, static fn(): Container => Compile::container($configure));
    }

    /** @return iterable<string, array{\Closure(Container): mixed, non-empty-list<string>}> */
    public static function lazyCaptives(): iterable
    {
        yield 'a shared one' => [static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->lazy(After::class);
        }, [After::class, LoggerInterface::class]];
        yield 'one that a shared service holds' => [static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->bind(Hook::class, static fn(): Hook => new Hook(static fn(): null => null));
            $c->lazy(After::class, scope: Scope::Transient);
            $c->singleton(LateGraph::class);
        }, [LateGraph::class, After::class, LoggerInterface::class]];
    }

    /**
     * @param \Closure(Container): mixed $configure
     * @param non-empty-list<string>     $chain
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('lazyCaptives')]
    public function aLazyServiceIsRefusedWhenItIsUsed(\Closure $configure, array $chain): void
    {
        $container = new Container();
        $configure($container);
        $container->beginScope('request');
        $service = $container->get($chain[0]);
        $lazy = $service instanceof LateGraph ? $service->after : $service;
        self::assertInstanceOf(After::class, $lazy);

        self::refused($chain, static fn(): LoggerInterface => $lazy->logger);
    }

    /**
     * @param \Closure(Container): mixed $configure
     * @param non-empty-list<string>     $chain
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('lazyCaptives')]
    public function aLazyServiceIsRefusedWhenItIsCompiled(\Closure $configure, array $chain): void
    {
        self::refused($chain, static fn(): Container => Compile::container($configure));
    }

    /** @return iterable<string, array{\Closure(Container): mixed, non-empty-list<string>}> */
    public static function captivesOfRunTime(): iterable
    {
        yield 'a shared service that was not compiled' => [
            static fn(Container $c) => $c->singleton('report', ReadonlyReport::class),
            ['report', LoggerInterface::class],
        ];
        yield 'a shared alias of a compiled service that is not shared' => [
            static fn(Container $c) => $c->singleton('alias', CacheInterface::class),
            ['alias', CacheInterface::class, LoggerInterface::class],
        ];
        yield 'a shared alias of a compiled service that is lazy' => [
            static fn(Container $c) => $c->singleton('alias', 'lazy'),
            ['alias', 'lazy', LoggerInterface::class],
        ];
        yield 'a lazy service that was not compiled' => [
            static fn(Container $c) => $c->lazy(After::class),
            [After::class, LoggerInterface::class],
        ];
        yield 'a compiled one, of what came to belong to the scope' => [
            static fn(Container $c) => $c->scoped(SimpleService::class),
            [ServiceWithObjectDefault::class, SimpleService::class],
        ];
    }

    /**
     * @param \Closure(Container): mixed $change
     * @param non-empty-list<string>     $chain
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('captivesOfRunTime')]
    public function whatIsBoundAtRunTimeIsRefusedAsWell(\Closure $change, array $chain): void
    {
        $container = Compile::container(static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->bind(CacheInterface::class, RedisCache::class);
            $c->lazy('lazy', After::class, Scope::Transient);
            $c->singleton(ServiceWithObjectDefault::class);
        });
        $change($container);
        $container->beginScope('request');

        self::refused($chain, static function () use ($container, $chain): void {
            $service = $container->get($chain[0]);
            $service instanceof After && $service->logger->log('used');
        });
    }

    /** @return iterable<string, array{bool}> */
    public static function modes(): iterable
    {
        yield 'plain' => [false];
        yield 'compiled' => [true];
    }

    /** The compiler knows only that the provider gives the mailer. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('modes')]
    public function whatADeferredProviderBindsIsCheckedWhenItIsGiven(bool $compiled): void
    {
        $container = self::container($compiled, static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->bind(CacheInterface::class, MemoryCache::class);
            $c->singleton(NullableDependencies::class);
            $c->addProvider(new DeferredMailProvider());
        });
        $compiled && $container->addProvider(new DeferredMailProvider());
        $container->beginScope('request');

        self::refused(
            [NullableDependencies::class, MailerInterface::class, LoggerInterface::class],
            static fn(): mixed => $container->get(NullableDependencies::class),
        );
    }

    #[Test]
    #[DataProvider('modes')]
    public function aServiceOfTheScopeAndOneThatIsNotSharedFollowTheRequest(bool $compiled): void
    {
        $container = self::container($compiled, static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->scoped(RedisCache::class);
            $c->lazy('lazy', After::class, Scope::Scoped);
            $c->bind(ReadonlyReport::class);
        });
        $loggers = [];

        foreach (['first', 'second'] as $request) {
            $container->beginScope('request');
            $logger = $container->get(LoggerInterface::class);

            self::assertSame($logger, Resolve::typed($container, RedisCache::class)->logger);
            self::assertSame($logger, Resolve::typed($container, ReadonlyReport::class)->logger);
            self::assertSame($logger, Resolve::typed($container, After::class, 'lazy')->logger);

            $container->endScope('request');
            $loggers[$request] = $logger;
        }

        self::assertNotSame($loggers['first'], $loggers['second']);
    }

    #[Test]
    #[DataProvider('modes')]
    public function aSharedServiceMayAskForOneOfTheScopeWhenItIsUsed(bool $compiled): void
    {
        $container = self::container($compiled, static function (Container $c): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->singleton(Locator::class);
        });
        $loggers = [];

        foreach (['first', 'second'] as $request) {
            $container->beginScope('request');
            $loggers[$request] = Resolve::typed($container, Locator::class)->container->get(LoggerInterface::class);
            $container->endScope('request');
        }

        self::assertNotSame($loggers['first'], $loggers['second']);
    }

    /** Whether they keep it is not for the container to know. */
    #[Test]
    #[DataProvider('modes')]
    public function aConstructorOrAFactoryThatAsksByItselfIsAnswered(bool $compiled): void
    {
        $asked = new \ArrayObject();
        $ask = static fn(Container $c): mixed => $asked[] = $c->get(RedisCache::class);
        $atRunTime = static function (Container $c) use ($ask): void {
            $c->bind(Hook::class, static fn(): Hook => new Hook($ask));
            $c->singleton('factory', $ask);
        };
        $container = self::container($compiled, static function (Container $c) use ($atRunTime): void {
            $c->scoped(LoggerInterface::class, FileLogger::class);
            $c->bind(RedisCache::class);
            $c->singleton(Hooked::class);
            $atRunTime($c);
        });
        $compiled && $atRunTime($container);
        $container->beginScope('request');

        $container->get(Hooked::class);
        $container->get('factory');

        self::assertContainsOnlyInstancesOf(RedisCache::class, $asked);
        self::assertCount(2, $asked);
    }

    /** @param \Closure(Container): mixed $configure */
    private static function container(bool $compiled, \Closure $configure): Container
    {
        if ($compiled) {
            return Compile::container($configure);
        }

        $container = new Container();
        $configure($container);

        return $container;
    }

    /**
     * @param non-empty-list<string> $chain
     * @param \Closure(): mixed      $ask
     */
    private static function refused(array $chain, \Closure $ask): void
    {
        try {
            $ask();
        } catch (CaptiveDependencyException $refused) {
            self::assertSame(DiCode::CaptiveDependency->value, $refused->getCode());
            self::assertSame($chain, $refused->chain);
            self::assertSame('request', $refused->scope);
            self::assertStringContainsString("'{$chain[0]}' is shared and would keep '{$chain[\count($chain) - 1]}'", $refused->getMessage());

            return;
        }

        self::fail('A shared service was given one of the request.');
    }
}
