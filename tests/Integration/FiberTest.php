<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\ScopeException;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\Provider\DeferredMailProvider;
use KaririCode\DependencyInjection\Tests\Fixture\RecordingDispatcher;
use KaririCode\DependencyInjection\Tests\Fixture\RequestContext;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceA;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceB;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;
use KaririCode\DependencyInjection\Tests\Fixture\SuspendingService;
use KaririCode\DependencyInjection\Tests\Fixture\SuspendingServiceUser;
use KaririCode\DependencyInjection\Tests\Support\Compile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Fibers that share one container, runtime and compiled (ADR-013). */
final class FiberTest extends TestCase
{
    /** @return iterable<string, array{bool}> */
    public static function modes(): iterable
    {
        yield 'runtime' => [false];
        yield 'compiled' => [true];
    }

    #[Test]
    #[DataProvider('modes')]
    public function aServiceThatAnotherFiberIsBuildingIsNotACycle(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->bind(SuspendingServiceUser::class));

        [$first, $second] = self::interleave(
            static fn(): mixed => $container->get(SuspendingServiceUser::class),
            static fn(): mixed => $container->get(SuspendingServiceUser::class),
        );

        self::assertInstanceOf(SuspendingServiceUser::class, $first);
        self::assertInstanceOf(SuspendingServiceUser::class, $second);
        self::assertNotSame($first, $second);
    }

    #[Test]
    #[DataProvider('modes')]
    public function everyFiberGetsTheSharedServiceBuiltFirst(bool $compiled): void
    {
        $container = self::container($compiled, static function (Container $c): void {
            $c->singleton(SuspendingService::class);
            $c->bind(SuspendingServiceUser::class);
        });

        [$first, $second] = self::interleave(
            static fn(): mixed => $container->get(SuspendingServiceUser::class),
            static fn(): mixed => $container->get(SuspendingServiceUser::class),
        );

        self::assertInstanceOf(SuspendingServiceUser::class, $first);
        self::assertInstanceOf(SuspendingServiceUser::class, $second);
        self::assertSame($first->service, $second->service);
        self::assertSame($first->service, $container->get(SuspendingService::class));
    }

    #[Test]
    public function aCycleInsideAFiberIsStillACycle(): void
    {
        $container = new Container();
        $other = new \Fiber(static fn(): mixed => $container->get(SuspendingService::class));
        $other->start();
        $cyclic = new \Fiber(static fn(): mixed => $container->get(ServiceA::class));

        try {
            $cyclic->start();
            self::fail('The cycle must be found.');
        } catch (CircularDependencyException $exception) {
            self::assertSame([ServiceA::class, ServiceB::class, ServiceA::class], $exception->chain);
        }
    }

    #[Test]
    public function whatADeferredProviderGivesIsNotTakenForACycle(): void
    {
        $container = new Container();
        $container->bind(CacheInterface::class, MemoryCache::class);
        $container->singleton(LoggerInterface::class, static function (): FileLogger {
            \Fiber::suspend();

            return new FileLogger();
        });
        $container->addProvider(new DeferredMailProvider());

        [$logger, $mailer] = self::interleave(
            static fn(): mixed => $container->get(LoggerInterface::class),
            static fn(): mixed => $container->get(MailerInterface::class),
        );

        self::assertInstanceOf(SmtpMailer::class, $mailer);
        self::assertSame($logger, $mailer->logger);
    }

    #[Test]
    public function aFailureIsReportedThoughAnotherFiberIsBuilding(): void
    {
        $events = new RecordingDispatcher();
        $container = new Container($events);
        $other = new \Fiber(static fn(): mixed => $container->get(SuspendingService::class));
        $other->start();

        try {
            $container->get('missing');
            self::fail('Nothing provides the id.');
        } catch (\Psr\Container\NotFoundExceptionInterface) {
            self::assertCount(1, $events->events);
        }
    }

    #[Test]
    #[DataProvider('modes')]
    public function eachFiberHasTheScopeItBegan(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->scoped(RequestContext::class));
        $serve = static function () use ($container): array {
            $container->beginScope('request');
            $first = $container->get(RequestContext::class);
            \Fiber::suspend();
            $second = $container->get(RequestContext::class);
            $container->endScope('request');

            return [$first, $second];
        };

        [$one, $two] = self::interleave($serve, $serve);

        self::assertIsArray($one);
        self::assertIsArray($two);
        self::assertSame($one[0], $one[1]);
        self::assertSame($two[0], $two[1]);
        self::assertNotSame($one[0], $two[0]);
        self::assertSame([], $container->scopes->activeScopes());
    }

    #[Test]
    public function aScopeBegunOutsideAnyFiberIsSeenByAll(): void
    {
        $container = new Container();
        $container->scoped(RequestContext::class);
        $container->beginScope('request');
        $context = $container->get(RequestContext::class);

        [$first, $second] = self::interleave(
            static fn(): mixed => $container->get(RequestContext::class),
            static fn(): mixed => $container->get(RequestContext::class),
        );

        self::assertSame([$context, $context], [$first, $second]);
    }

    #[Test]
    #[DataProvider('modes')]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function theScopeOfAFiberIsNotSeenOutsideIt(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->scoped(RequestContext::class));
        $owner = self::fiberInsideItsScope($container);

        self::assertFalse($owner->isTerminated());
        self::assertFalse($container->scopes->isActive('request'));
        $this->expectException(ScopeException::class);
        $this->expectExceptionCode(3120);

        $container->get(RequestContext::class);
    }

    #[Test]
    #[DataProvider('modes')]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function theScopeOfAFiberIsNotSeenByAnother(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->scoped(RequestContext::class));
        $owner = self::fiberInsideItsScope($container);
        $other = new \Fiber(static fn(): mixed => $container->get(RequestContext::class));

        self::assertFalse($owner->isTerminated());
        $this->expectException(ScopeException::class);
        $this->expectExceptionCode(3120);

        $other->start();
    }

    #[Test]
    public function aFiberSeesEveryScopeItBeganAndTheOnesOfTheApplication(): void
    {
        $container = new Container();
        $container->beginScope('application');

        [$scopes] = self::interleave(static function () use ($container): array {
            $container->beginScope('request');
            $container->beginScope('transaction');

            return $container->scopes->activeScopes();
        });

        self::assertSame(['request', 'transaction', 'application'], $scopes);
        self::assertSame(['application'], $container->scopes->activeScopes());
    }

    #[Test]
    public function fibersInOneScopeGetTheInstanceBuiltFirst(): void
    {
        $container = new Container();
        $container->scoped(SuspendingService::class);
        $container->beginScope('request');
        $get = static fn(): mixed => $container->get(SuspendingService::class);

        [$first, $second] = self::interleave($get, $get);

        self::assertInstanceOf(SuspendingService::class, $first);
        self::assertSame($first, $second);
    }

    #[Test]
    public function aReplacedServiceIsForgottenByEveryFiber(): void
    {
        $container = new Container();
        $container->scoped(RequestContext::class);

        [$sameInstance] = self::interleave(static function () use ($container): bool {
            $container->beginScope('request');
            $before = $container->get(RequestContext::class);
            $container->replace(RequestContext::class, RequestContext::class);

            return $before === $container->get(RequestContext::class);
        });

        self::assertFalse($sameInstance);
    }

    /**
     * Returns a suspended Fiber that began 'request' and holds its context.
     *
     * @return \Fiber<mixed, mixed, mixed, mixed>
     */
    private static function fiberInsideItsScope(Container $container): \Fiber
    {
        $owner = new \Fiber(static function () use ($container): void {
            $container->beginScope('request');
            $container->get(RequestContext::class);
            \Fiber::suspend();
        });
        $owner->start();

        return $owner;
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
     * Starts every task before any of them continues, the last one started
     * finishing first.
     *
     * @param \Closure(): mixed ...$tasks
     *
     * @return list<mixed>
     */
    private static function interleave(\Closure ...$tasks): array
    {
        $fibers = array_map(static fn(\Closure $task): \Fiber => new \Fiber($task), array_values($tasks));

        foreach ($fibers as $fiber) {
            $fiber->start();
        }

        foreach (array_reverse($fibers) as $fiber) {
            while (! $fiber->isTerminated()) {
                $fiber->resume();
            }
        }

        return array_map(static fn(\Fiber $fiber): mixed => $fiber->getReturn(), $fibers);
    }
}
