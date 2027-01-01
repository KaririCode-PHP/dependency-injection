<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core;

use KaririCode\DependencyInjection\Attribute\Inject;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Provider\DeferredProvider;
use KaririCode\DependencyInjection\Tests\Fixture\AbstractService;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\PrivateConstructorService;
use KaririCode\DependencyInjection\Tests\Fixture\Provider\DeferredMailProvider;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithDefaults;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ContainerInvocationTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        $this->container = new Container();
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
    }

    #[Test]
    public function makeBuildsANewInstanceWithOverrides(): void
    {
        $this->container->singleton(ServiceWithDefaults::class);
        $cached = Resolve::typed($this->container, ServiceWithDefaults::class);

        $made = $this->container->make(ServiceWithDefaults::class, ['retries' => 10]);
        self::assertInstanceOf(ServiceWithDefaults::class, $made);

        self::assertNotSame($cached, $made);
        self::assertSame(10, $made->retries);
        self::assertSame(3, $cached->retries);
    }

    #[Test]
    public function makeFollowsAliasesAndAppliesDecorators(): void
    {
        $this->container->bind(CacheInterface::class, MemoryCache::class);
        $this->container->bind(MailerInterface::class, SmtpMailer::class);
        $this->container->bind('mailer', MailerInterface::class);
        $this->container->decorate(FileLogger::class, CachingLogger::class);

        self::assertInstanceOf(SmtpMailer::class, $this->container->make('mailer'));
        self::assertInstanceOf(CachingLogger::class, $this->container->make(FileLogger::class));
    }

    #[Test]
    public function makeRejectsFactoryBindings(): void
    {
        $this->container->bind('factory', static fn(): FileLogger => new FileLogger());

        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);
        $this->expectExceptionMessage('make() needs a class binding');

        $this->container->make('factory');
    }

    #[Test]
    public function callResolvesServicesDefaultsAndOverrides(): void
    {
        $result = $this->container->call(
            static fn(LoggerInterface $logger, string $message, string $suffix = '!'): string => $logger::class . ':' . $message . $suffix,
            ['message' => 'hi'],
        );

        self::assertSame(FileLogger::class . ':hi!', $result);
    }

    #[Test]
    public function callHonoursInjectAttribute(): void
    {
        $this->container->instance('app.name', 'KaririCode');

        self::assertSame('KaririCode', $this->container->call(
            static fn(#[Inject('app.name')] string $name): string => $name,
        ));
    }

    #[Test]
    public function callSpreadsVariadicOverrides(): void
    {
        self::assertSame('a,b', $this->container->call(
            static fn(string ...$parts): string => implode(',', $parts),
            ['parts' => ['a', 'b']],
        ));
    }

    #[Test]
    public function callAcceptsEveryCallableForm(): void
    {
        $logger = new FileLogger();
        $this->container->call($logger->log(...), ['message' => 'from array callable']);

        self::assertSame(['from array callable'], $logger->logs);
        self::assertInstanceOf(
            PrivateConstructorService::class,
            $this->container->call(PrivateConstructorService::class . '::create'),
        );
    }

    #[Test]
    public function makeDetectsAliasCycles(): void
    {
        $this->container->bind('first', 'second');
        $this->container->bind('second', 'first');

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('first → second → first');

        $this->container->make('first');
    }

    #[Test]
    public function callUsesTheClosureScopeForContextualBindings(): void
    {
        $this->container->when(self::class)->needs(LoggerInterface::class)->give(CustomLogger::class);

        self::assertInstanceOf(CustomLogger::class, $this->container->call(static fn(LoggerInterface $logger): LoggerInterface => $logger));
    }

    #[Test]
    public function callAcceptsFunctionsWithoutAClassScope(): void
    {
        self::assertSame('abab', $this->container->call('str_repeat', ['string' => 'ab', 'times' => 2]));
    }

    #[Test]
    public function makeRejectsUnknownAndAbstractTargets(): void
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

    /** @return iterable<string, array{string}> ids that has() knows and get() gives a value for */
    public static function idsOfValues(): iterable
    {
        yield 'a value' => ['settings'];
        yield 'an alias of it' => ['options'];
        yield 'an object for an interface' => [DeferredProvider::class];
        yield 'an object for a class that cannot be built' => [AbstractService::class];
        yield 'the container itself' => [ContainerInterface::class];
    }

    /** 3110 said that the id is not in the container. */
    #[DataProvider('idsOfValues')]
    #[Test]
    public function makeSaysThatAValueTakesNoOverrides(string $id): void
    {
        $this->container->instance('settings', ['format' => 'pdf']);
        $this->container->bind('options', 'settings');
        $this->container->instance(DeferredProvider::class, new DeferredMailProvider());
        $this->container->instance(AbstractService::class, new class extends AbstractService {
            public function handle(): string
            {
                return 'given';
            }
        });

        self::assertTrue($this->container->has($id));
        $this->expectExceptionObject(BindingException::overridesNeedAClassBinding($id));
        $this->container->make($id);
    }

    /** A class can be built anew although one of its objects was given. */
    #[Test]
    public function makeStillBuildsAClassThatHasAValue(): void
    {
        $given = new FileLogger();
        $this->container->instance(FileLogger::class, $given);

        $made = $this->container->make(FileLogger::class);

        self::assertInstanceOf(FileLogger::class, $made);
        self::assertNotSame($given, $made);
    }
}
