<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Compiler\CompiledBindings;
use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\CompiledTables;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Event\ServiceResolved;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\ExplodingService;
use KaririCode\DependencyInjection\Tests\Fixture\ExplodingServiceUser;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LegacyDefinitions;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\NullableDependencies;
use KaririCode\DependencyInjection\Tests\Fixture\Provider\DeferredMailProvider;
use KaririCode\DependencyInjection\Tests\Fixture\ReadonlyReport;
use KaririCode\DependencyInjection\Tests\Fixture\RecordingDispatcher;
use KaririCode\DependencyInjection\Tests\Fixture\RedisCache;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithObjectDefault;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;
use KaririCode\DependencyInjection\Tests\Fixture\WrappedDefinitions;
use KaririCode\DependencyInjection\Tests\Support\Compile;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Compiled services build each other without the container, unless the
 * application gave it something to add at run time (ADR-013).
 */
final class DirectResolutionTest extends TestCase
{
    #[Test]
    public function decoratorsKnownWhenCompilingWrapNestedServices(): void
    {
        $container = Compile::container(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->bind(CacheInterface::class, MemoryCache::class);
            $c->bind(ReadonlyReport::class);
            $c->decorate(LoggerInterface::class, CachingLogger::class);
            $c->decorate(LoggerInterface::class, AuditLogger::class, 10);
        });

        $logger = Resolve::typed($container, ReadonlyReport::class)->logger;

        self::assertInstanceOf(AuditLogger::class, $logger);
        self::assertInstanceOf(MemoryCache::class, $logger->cache);
        self::assertInstanceOf(CachingLogger::class, $logger->inner);
        self::assertInstanceOf(FileLogger::class, $logger->inner->inner);
        self::assertSame($logger, $container->get(LoggerInterface::class));
    }

    #[Test]
    public function aDecoratorAddedAtRunTimeWrapsNestedServices(): void
    {
        $container = self::report();
        $container->decorate(LoggerInterface::class, CachingLogger::class);

        $logger = Resolve::typed($container, ReadonlyReport::class)->logger;

        self::assertInstanceOf(CachingLogger::class, $logger);
        self::assertInstanceOf(FileLogger::class, $logger->inner);
        self::assertSame($logger, $container->get(LoggerInterface::class));
    }

    #[Test]
    public function aTransientServiceIsDecoratedAtRunTimeToo(): void
    {
        $container = Compile::container(static function (Container $c): void {
            $c->bind(LoggerInterface::class, FileLogger::class);
            $c->bind(ReadonlyReport::class);
        });
        $container->decorate(LoggerInterface::class, CachingLogger::class);

        self::assertInstanceOf(CachingLogger::class, Resolve::typed($container, ReadonlyReport::class)->logger);
        self::assertInstanceOf(CachingLogger::class, $container->get(LoggerInterface::class));
    }

    #[Test]
    public function anInstanceGivenAtRunTimeReachesNestedServices(): void
    {
        $container = self::report();
        $logger = new CustomLogger();
        $container->instance(LoggerInterface::class, $logger);

        self::assertSame($logger, Resolve::typed($container, ReadonlyReport::class)->logger);
    }

    #[Test]
    public function aNullGivenAtRunTimeReachesTheParameterThatAcceptsIt(): void
    {
        $container = Compile::container(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->bind(CacheInterface::class, MemoryCache::class);
            $c->bind(MailerInterface::class, SmtpMailer::class);
            $c->bind(NullableDependencies::class);
        });

        self::assertInstanceOf(SmtpMailer::class, Resolve::typed($container, NullableDependencies::class)->mailer);

        $container->instance(MailerInterface::class, null);

        self::assertNull(Resolve::typed($container, NullableDependencies::class)->mailer);
    }

    #[Test]
    public function aSharedFactoryThatGivesNullRunsOnceForEveryCompiledServiceThatAsks(): void
    {
        $runs = 0;
        $configure = static function (Container $c) use (&$runs): void {
            $c->singleton(MailerInterface::class, static function () use (&$runs): null {
                ++$runs;

                return null;
            });
        };
        $container = Compile::container(static function (Container $c) use ($configure): void {
            $configure($c);
            $c->bind(NullableDependencies::class);
        });
        $configure($container);

        self::assertNull(Resolve::typed($container, NullableDependencies::class)->mailer);
        self::assertNull(Resolve::typed($container, NullableDependencies::class)->mailer);
        self::assertSame(1, $runs);
    }

    #[Test]
    public function aClassWithoutABindingIsCompiledAndGivesWayToOneBoundAtRunTime(): void
    {
        $container = Compile::container(static fn(Container $c) => $c->bind(ServiceWithObjectDefault::class));
        $bound = new SimpleService();

        self::assertNotSame($bound, Resolve::typed($container, ServiceWithObjectDefault::class)->service);
        self::assertInstanceOf(SimpleService::class, $container->get(SimpleService::class));

        $container->bind(SimpleService::class, static fn(): SimpleService => $bound);

        self::assertSame($bound, Resolve::typed($container, ServiceWithObjectDefault::class)->service);
        self::assertSame($bound, $container->get(SimpleService::class));
    }

    #[Test]
    public function aDeferredProviderIsStillLoadedByANestedService(): void
    {
        $configure = static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->bind(CacheInterface::class, MemoryCache::class);
            $c->bind(MailerInterface::class, SmtpMailer::class);
            $c->bind(NullableDependencies::class);
        };
        $provider = new DeferredMailProvider();
        $container = Compile::container($configure);
        $container->addProvider($provider);

        self::assertInstanceOf(SmtpMailer::class, Resolve::typed($container, NullableDependencies::class)->mailer);
        self::assertSame([1, 1], [$provider->registered, $provider->booted]);
    }

    #[Test]
    public function everyNestedServiceIsReportedWhenSomethingListens(): void
    {
        $events = new RecordingDispatcher();
        $container = Compile::container(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->bind(ReadonlyReport::class);
        }, $events);
        $container->get(ReadonlyReport::class);

        self::assertSame(
            [LoggerInterface::class, ReadonlyReport::class],
            array_map(static fn(object $event): string => $event instanceof ServiceResolved ? $event->id : $event::class, $events->events),
        );
    }

    #[Test]
    public function aFailureNamesTheNestedServiceThatFailed(): void
    {
        $container = Compile::container(static function (Container $c): void {
            $c->bind(ExplodingService::class);
            $c->singleton('user', ExplodingServiceUser::class);
            $c->bind('entry', 'user');
        });

        try {
            $container->get('entry');
            self::fail('The constructor throws.');
        } catch (ContainerException $exception) {
            self::assertSame(3112, $exception->getCode());
            self::assertSame(ExplodingService::class, $exception->serviceId);
            self::assertSame('constructor failure', $exception->getPrevious()?->getMessage());
        }
    }

    /** @return iterable<string, array{\Closure(Container): mixed|class-string, int}> */
    public static function failuresAtRunTime(): iterable
    {
        yield 'the constructor throws' => [ExplodingService::class, 3112];
        yield 'the factory throws' => [static fn(): never => throw new \RuntimeException('no connection'), 3113];
        yield 'the factory asks for a missing service' => [static fn(Container $c): mixed => $c->get('missing'), 3115];
    }

    /** @param \Closure(Container): mixed|class-string $concrete */
    #[Test]
    #[DataProvider('failuresAtRunTime')]
    public function aRunTimeServiceThatFailsIsNotBlamedOnTheCompiledOneThatNeedsIt(\Closure|string $concrete, int $code): void
    {
        $container = Compile::container(static function (Container $c): void {
            $c->bind(LoggerInterface::class, static fn(): FileLogger => new FileLogger());
            $c->bind(ReadonlyReport::class);
        });
        $container->bind(LoggerInterface::class, \is_string($concrete) ? $concrete : static fn(): mixed => $concrete($container));

        try {
            $container->get(ReadonlyReport::class);
            self::fail('What it needs fails.');
        } catch (ContainerException $exception) {
            self::assertSame($code, $exception->getCode());
            self::assertSame(LoggerInterface::class, $exception->serviceId);
        }
    }

    #[Test]
    public function aClassCompiledWithoutABindingIsReplacedAndGivenAtRunTimeToo(): void
    {
        $configure = static fn(Container $c) => $c->bind(ServiceWithObjectDefault::class);
        $service = new SimpleService();

        $given = Compile::container($configure);
        $given->instance(SimpleService::class, $service);
        self::assertSame($service, Resolve::typed($given, ServiceWithObjectDefault::class)->service);

        $replaced = Compile::container($configure);
        $replaced->replace(SimpleService::class, static fn(): SimpleService => $service);
        self::assertSame($service, Resolve::typed($replaced, ServiceWithObjectDefault::class)->service);
    }

    #[Test]
    public function whatIsReplacedAtRunTimeTakesThePlaceOfWhatWasCompiledAndKeepsItsScope(): void
    {
        $container = self::report();
        $container->replace(LoggerInterface::class, CustomLogger::class);

        $logger = $container->get(LoggerInterface::class);

        self::assertInstanceOf(CustomLogger::class, $logger);
        self::assertSame($logger, $container->get(LoggerInterface::class));
        self::assertSame($logger, Resolve::typed($container, ReadonlyReport::class)->logger);

        $container->replace(LoggerInterface::class, FileLogger::class);

        self::assertInstanceOf(FileLogger::class, Resolve::typed($container, ReadonlyReport::class)->logger);
    }

    #[Test]
    public function aBindingRegisteredAgainAtRunTimeIsTheCompiledOneOnlyWhenItSaysTheSame(): void
    {
        $same = self::report();
        $same->singleton(LoggerInterface::class, FileLogger::class);
        $other = self::report();
        $other->bind(LoggerInterface::class, CustomLogger::class);

        self::assertInstanceOf(FileLogger::class, Resolve::typed($same, ReadonlyReport::class)->logger);
        self::assertSame($same->get(LoggerInterface::class), $same->get(LoggerInterface::class));
        self::assertInstanceOf(CustomLogger::class, Resolve::typed($other, ReadonlyReport::class)->logger);
        self::assertNotSame($other->get(LoggerInterface::class), $other->get(LoggerInterface::class));
    }

    /** Looking for a binding in the generated class costs more the more services were compiled. */
    #[Test]
    public function whatWasNotCompiledIsRegisteredWithoutLookingForItsBinding(): void
    {
        $definitions = $this->createMock(CompiledBindings::class);
        $definitions->method('has')->willReturn(false);
        $definitions->expects(self::never())->method('binding');
        $container = Container::fromCompiled($definitions);

        $container->singleton('given', static fn(): SimpleService => new SimpleService());
        $container->replace('given', static fn(): FileLogger => new FileLogger());

        self::assertInstanceOf(FileLogger::class, $container->get('given'));
    }

    /** They were validated when compiling, and most requests use few of them. */
    #[Test]
    public function decoratorsThatWereCompiledAreLoadedWhenTheyAreUsed(): void
    {
        $definitions = self::createStub(CompiledBindings::class);
        $definitions->method('configure')->willReturnCallback(static fn(Container $c) => $c->decorate('given', 'Missing\\Decorator'));
        $container = Container::fromCompiled($definitions);
        $container->singleton('given', SimpleService::class);
        $refused = [];

        foreach ([static fn(): mixed => $container->get('given'), static fn() => $container->decorate('other', 'Missing\\Decorator')] as $use) {
            try {
                $use();
            } catch (BindingException $exception) {
                $refused[] = $exception->getCode();
            }
        }

        self::assertSame([3106, 3106], $refused);
    }

    /** binding() builds an object and has a branch for each compiled service, which PHP prepares at the first call. */
    #[Test]
    public function makeReadsTheTableOfTheClassAndNoBinding(): void
    {
        $definitions = $this->createMock(CompiledTables::class);
        $definitions->method('has')->willReturn(true);
        $definitions->method('concrete')->willReturnMap([['log', LoggerInterface::class], [LoggerInterface::class, FileLogger::class]]);
        $definitions->expects(self::never())->method('binding');
        $definitions->expects(self::never())->method('configure');

        self::assertInstanceOf(FileLogger::class, Container::fromCompiled($definitions)->make('log'));
    }

    /** @return iterable<string, array{\Closure(CompiledDefinitions): CompiledDefinitions}> */
    public static function waysToGiveADefinition(): iterable
    {
        yield 'the generated class' => [static fn(CompiledDefinitions $generated): CompiledDefinitions => $generated];
        yield 'a class of the application around it' => [static fn(CompiledDefinitions $generated): CompiledDefinitions => new WrappedDefinitions($generated)];
    }

    /** @param \Closure(CompiledDefinitions): CompiledDefinitions $given */
    #[DataProvider('waysToGiveADefinition')]
    #[Test]
    public function theDecoratorsAndContextualBindingsOfTheClassHold(\Closure $given): void
    {
        $source = new Container();
        $source->singleton(LoggerInterface::class, FileLogger::class);
        $source->singleton(CacheInterface::class, MemoryCache::class);
        $source->decorate(LoggerInterface::class, AuditLogger::class, 10);
        $source->decorate(LoggerInterface::class, CachingLogger::class);
        $source->when(ReadonlyReport::class)->needs(LoggerInterface::class)->give(CustomLogger::class);
        $definitions = $given(Compile::definitions($source));

        $container = Container::fromCompiled($definitions);

        self::assertInstanceOf(AuditLogger::class, $container->get(LoggerInterface::class));
        self::assertInstanceOf(CustomLogger::class, Resolve::typed($container, ReadonlyReport::class)->logger);

        $container->when(ReadonlyReport::class)->needs(LoggerInterface::class)->give(FileLogger::class);
        $other = Container::fromCompiled($definitions);
        self::assertInstanceOf(CustomLogger::class, Resolve::typed($other, ReadonlyReport::class)->logger, 'what one container changes is not in the class');
    }

    #[Test]
    public function aCompiledServiceTakesATagAtRunTime(): void
    {
        $container = self::report();
        $container->tag(LoggerInterface::class, 'late');

        self::assertSame([$container->get(LoggerInterface::class)], $container->tagged('late'));
    }

    #[Test]
    public function compiledDefinitionsSayWhatTheyWereCompiledFrom(): void
    {
        $source = new Container();
        $source->register(new Binding(id: 'cache', concrete: RedisCache::class, scope: Scope::Scoped, scopeName: 'request', lazy: true, tags: ['store', 'fast']));
        $source->bind(LoggerInterface::class, FileLogger::class);
        $definitions = Compile::definitions($source);

        self::assertInstanceOf(CompiledBindings::class, $definitions);
        self::assertEquals($source->bindings->all(), [
            'cache' => $definitions->binding('cache'),
            LoggerInterface::class => $definitions->binding(LoggerInterface::class),
        ]);
        self::assertNull($definitions->binding('missing'));
    }

    #[Test]
    public function aValueBehindADecoratedAliasIsLeftAsItIs(): void
    {
        $container = Compile::container(static function (Container $c): void {
            $c->instance('app.logger', new FileLogger());
            $c->bind(LoggerInterface::class, 'app.logger');
            $c->decorate(LoggerInterface::class, CachingLogger::class);
        });

        $container->instance('app.logger', 'none');
        self::assertSame('none', $container->get(LoggerInterface::class));

        $container->instance('app.logger', new FileLogger());
        self::assertInstanceOf(CachingLogger::class, $container->get(LoggerInterface::class));
    }

    #[Test]
    public function aMissingRunTimeDependencyNamesTheServiceThatAsked(): void
    {
        $container = Compile::container(static function (Container $c): void {
            $c->bind(LoggerInterface::class, static fn(): FileLogger => new FileLogger());
            $c->bind(CacheInterface::class, RedisCache::class);
            $c->bind('entry', CacheInterface::class);
        });

        try {
            $container->get('entry');
            self::fail('The factory was not registered again.');
        } catch (ContainerException $exception) {
            self::assertSame(3115, $exception->getCode());
            self::assertSame(CacheInterface::class, $exception->serviceId);
        }
    }

    #[Test]
    public function aClassGeneratedBeforeThisReleaseStillWorks(): void
    {
        $container = Container::fromCompiled(new LegacyDefinitions());
        $logger = Resolve::typed($container, ReadonlyReport::class)->logger;

        self::assertInstanceOf(CachingLogger::class, $logger);
        self::assertInstanceOf(FileLogger::class, $logger->inner);
        self::assertSame($logger, $container->get(LoggerInterface::class));
    }

    /** @return iterable<string, array{\Closure(): Container}> */
    public static function discarded(): iterable
    {
        yield 'compiled services build each other' => [static fn(): Container => self::report()];
        yield 'the container takes part from the start' => [static fn(): Container => self::report(new RecordingDispatcher())];
        yield 'the container takes part after a change' => [static function (): Container {
            $container = self::report();
            $container->decorate(LoggerInterface::class, CachingLogger::class);

            return $container;
        }];
    }

    /** @param \Closure(): Container $boot */
    #[Test]
    #[DataProvider('discarded')]
    public function aDiscardedContainerIsFreedAtOnceWithItsServices(\Closure $boot): void
    {
        gc_disable();

        try {
            $container = $boot();
            $service = \WeakReference::create(Resolve::typed($container, LoggerInterface::class));
            $container->get(ReadonlyReport::class);
            $reference = \WeakReference::create($container);
            unset($container);

            self::assertNull($reference->get());
            self::assertNull($service->get());
        } finally {
            gc_enable();
        }
    }

    private static function report(?EventDispatcherInterface $events = null): Container
    {
        return Compile::container(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->bind(ReadonlyReport::class);
        }, $events);
    }
}
