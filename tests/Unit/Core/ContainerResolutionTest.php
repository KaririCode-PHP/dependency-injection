<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Tests\Fixture\AbstractService;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\ExplodingService;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\NotificationService;
use KaririCode\DependencyInjection\Tests\Fixture\PrivateConstructorService;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceA;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithDefaults;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;
use KaririCode\DependencyInjection\Tests\Fixture\VariadicHandler;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

final class ContainerResolutionTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        $this->container = new Container();
    }

    // ── PSR-11 ───────────────────────────────────────────────────────────

    #[Test]
    public function selfRegistersUnderBothIds(): void
    {
        self::assertInstanceOf(ContainerInterface::class, $this->container);
        self::assertSame($this->container, $this->container->get(Container::class));
        self::assertSame($this->container, $this->container->get(ContainerInterface::class));
    }

    #[Test]
    public function hasCoversEverySource(): void
    {
        $this->container->bind(LoggerInterface::class, FileLogger::class);
        $this->container->instance('nullable.parameter', null);
        $this->container->instance('prebuilt', new SimpleService());

        self::assertTrue($this->container->has(LoggerInterface::class));
        self::assertTrue($this->container->has('nullable.parameter'));
        self::assertTrue($this->container->has('prebuilt'));
        self::assertTrue($this->container->has(SimpleService::class));
    }

    #[Test]
    public function hasIsFalseForWhatGetCannotFind(): void
    {
        self::assertFalse($this->container->has('unknown.id'));
        self::assertFalse($this->container->has(MailerInterface::class));
        self::assertFalse($this->container->has(AbstractService::class));
        self::assertFalse($this->container->has(PrivateConstructorService::class));
    }

    #[Test]
    public function unknownIdThrowsNotFound(): void
    {
        try {
            $this->container->get('unknown.id');
            self::fail('Expected NotFoundException.');
        } catch (NotFoundException $exception) {
            self::assertInstanceOf(NotFoundExceptionInterface::class, $exception);
            self::assertSame(3110, $exception->getCode());
            self::assertSame('unknown.id', $exception->serviceId);
        }
    }

    #[Test]
    public function nonInstantiableClassThrowsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        $this->expectExceptionCode(3114);

        $this->container->get(AbstractService::class);
    }

    #[Test]
    public function missingDependencyIsNotReportedAsNotFound(): void
    {
        try {
            $this->container->get(NotificationService::class);
            self::fail('Expected ContainerException.');
        } catch (ContainerExceptionInterface $exception) {
            self::assertNotInstanceOf(NotFoundExceptionInterface::class, $exception);
            self::assertSame(3115, $exception->getCode());
            self::assertInstanceOf(NotFoundException::class, $exception->getPrevious());
        }
    }

    // ── Scopes and concretes ─────────────────────────────────────────────

    #[Test]
    public function transientBuildsEveryTime(): void
    {
        $this->container->bind(SimpleService::class);

        self::assertNotSame($this->container->get(SimpleService::class), $this->container->get(SimpleService::class));
    }

    #[Test]
    public function singletonIsSharedAndVisibleInDiagnostics(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);

        $logger = $this->container->get(LoggerInterface::class);

        self::assertSame($logger, $this->container->get(LoggerInterface::class));
        self::assertSame($logger, $this->container->singletons[LoggerInterface::class]);
    }

    #[Test]
    public function factoryReceivesTheContainer(): void
    {
        $this->container->singleton(LoggerInterface::class, static fn(Container $c): FileLogger => new FileLogger());
        $this->container->bind('with.container', static fn(Container $c): Container => $c);

        self::assertInstanceOf(FileLogger::class, $this->container->get(LoggerInterface::class));
        self::assertSame($this->container, $this->container->get('with.container'));
    }

    #[Test]
    public function aSharedFactoryThatGivesNullRunsOnce(): void
    {
        $runs = 0;
        $this->container->singleton('optional', static function () use (&$runs): null {
            ++$runs;

            return null;
        });
        $this->container->bind('alias', 'optional');

        self::assertNull($this->container->get('optional'));
        self::assertNull($this->container->get('alias'));
        self::assertNull($this->container->get('optional'));
        self::assertSame(1, $runs);
    }

    #[Test]
    public function aliasSharesTheTargetSingleton(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->container->bind('logger', LoggerInterface::class);

        self::assertSame($this->container->get(LoggerInterface::class), $this->container->get('logger'));
    }

    #[Test]
    public function instanceWinsOverBindingsAndCachedSingletons(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->container->get(LoggerInterface::class);

        $override = new FileLogger();
        $this->container->instance(LoggerInterface::class, $override);

        self::assertSame($override, $this->container->get(LoggerInterface::class));
    }

    #[Test]
    public function parametersIncludingNull(): void
    {
        $this->container->instance('app.name', 'KaririCode');
        $this->container->instance('app.optional', null);

        self::assertSame('KaririCode', $this->container->get('app.name'));
        self::assertNull($this->container->get('app.optional'));
    }

    // ── Auto-wiring ──────────────────────────────────────────────────────

    #[Test]
    public function autowiresConstructorDependencies(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->container->bind(CacheInterface::class, MemoryCache::class);

        $mailer = Resolve::typed($this->container, SmtpMailer::class);

        self::assertSame($this->container->get(LoggerInterface::class), $mailer->logger);
        self::assertInstanceOf(MemoryCache::class, $mailer->cache);
    }

    #[Test]
    public function defaultsAndNullablesFillUnresolvableParameters(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);

        $service = Resolve::typed($this->container, ServiceWithDefaults::class);

        self::assertSame(3, $service->retries);
        self::assertNull($service->cache);
    }

    #[Test]
    public function injectAttributeSelectsTheServiceId(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->container->bind(CacheInterface::class, MemoryCache::class);
        $this->container->singleton('mailer.primary', SmtpMailer::class);

        $service = Resolve::typed($this->container, NotificationService::class);

        self::assertSame($this->container->get('mailer.primary'), $service->mailer);
        self::assertInstanceOf(MemoryCache::class, $service->cache);
    }

    #[Test]
    public function variadicReceivesNothingWithoutOverride(): void
    {
        self::assertSame([], Resolve::typed($this->container, VariadicHandler::class)->loggers);
    }

    #[Test]
    public function unresolvableScalarThrows3111(): void
    {
        $service = new class ('value') {
            public function __construct(public string $value) {}
        };

        $this->expectException(ContainerException::class);
        $this->expectExceptionCode(3111);

        $this->container->get($service::class);
    }

    // ── Errors and cycles ────────────────────────────────────────────────

    #[Test]
    public function factoryFailureIsWrapped(): void
    {
        $this->container->bind('broken', static fn(): never => throw new \RuntimeException('boom'));

        try {
            $this->container->get('broken');
            self::fail('Expected ContainerException.');
        } catch (ContainerException $exception) {
            self::assertSame(3113, $exception->getCode());
            self::assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
        }
    }

    #[Test]
    public function missingServiceInsideFactoryIsAContainerError(): void
    {
        $this->container->bind('needs.missing', static fn(Container $c): mixed => $c->get('missing'));

        $this->expectException(ContainerException::class);
        $this->expectExceptionCode(3115);

        $this->container->get('needs.missing');
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aFailedResolutionReleasesTheCycleGuard(): void
    {
        $this->container->bind('flaky', static fn(): never => throw new \RuntimeException('down'));

        try {
            $this->container->get('flaky');
            self::fail('Expected a ContainerException.');
        } catch (ContainerException) {
        }

        $this->container->replace('flaky', SimpleService::class);

        self::assertInstanceOf(SimpleService::class, $this->container->get('flaky'));
    }

    #[Test]
    public function scalarResultsBypassDecorators(): void
    {
        $this->container->bind('answer', static fn(): int => 42);
        $this->container->decorate('answer', \KaririCode\DependencyInjection\Tests\Fixture\CachingLogger::class);

        self::assertSame(42, $this->container->get('answer'));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function detectsCyclesThroughAutowiring(): void
    {
        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionCode(3150);
        $this->expectExceptionMessage(ServiceA::class);

        $this->container->get(ServiceA::class);
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function detectsCyclesThroughFactories(): void
    {
        $this->container->singleton('a', static fn(Container $c): mixed => $c->get('b'));
        $this->container->singleton('b', static fn(Container $c): mixed => $c->get('a'));

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('a → b → a');

        $this->container->get('a');
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function detectsCyclesThroughAliases(): void
    {
        $this->container->bind('x', 'y');
        $this->container->bind('y', 'x');

        $this->expectException(CircularDependencyException::class);

        $this->container->get('x');
    }

    #[Test]
    public function taggedResolvesEveryTaggedService(): void
    {
        $this->container->singleton('first', FileLogger::class);
        $this->container->singleton('second', SimpleService::class);
        $this->container->tag('first', 'group');
        $this->container->tag('second', 'group');

        $services = $this->container->tagged('group');

        self::assertCount(2, $services);
        self::assertInstanceOf(FileLogger::class, $services[0]);
        self::assertSame([], $this->container->tagged('empty'));
    }

    #[Test]
    public function prebuiltObjectsAreReturnedAsIs(): void
    {
        $viaInstance = new SimpleService();
        $viaBinding = new SimpleService();
        $this->container->instance('prebuilt', $viaInstance);
        $this->container->register(new Binding('registered', $viaBinding));

        self::assertSame($viaInstance, $this->container->get('prebuilt'));
        self::assertSame($viaBinding, $this->container->get('registered'));
    }

    #[Test]
    public function unexpectedConstructorFailureIsWrappedWithItsCause(): void
    {
        try {
            $this->container->get(ExplodingService::class);
            self::fail('Expected a ContainerException.');
        } catch (ContainerException $exception) {
            self::assertSame(3112, $exception->getCode());
            self::assertInstanceOf(\LogicException::class, $exception->getPrevious());
        }
    }

    #[Test]
    public function aliasCyclesAreDetected(): void
    {
        $this->container->bind('first', 'second');
        $this->container->bind('second', 'first');

        $this->expectException(CircularDependencyException::class);

        $this->container->get('first');
    }

    #[Test]
    public function missingRuntimeBindingsIsEmptyWithoutCompiledDefinitions(): void
    {
        self::assertSame([], $this->container->missingRuntimeBindings());
    }
}
