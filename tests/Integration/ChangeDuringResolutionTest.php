<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
use KaririCode\DependencyInjection\Provider\DeferredProvider;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\NullableDependencies;
use KaririCode\DependencyInjection\Tests\Fixture\RecordingDispatcher;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\After;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Alone;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Before;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\FailingGraph;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\FailsAfterHook;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\FirstMailer;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Graph;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Hook;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Hooked;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\HookedLogger;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\HookedThroughLocator;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\LateGraph;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\MailedGraph;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\ReadsContainer;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Wrapped;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;
use KaririCode\DependencyInjection\Tests\Support\Compile;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * A constructor may hold the container and change it, or ask it for more,
 * while the graph that needs the object is under construction. What is
 * built afterwards sees the change, compiled or not (ADR-013).
 */
final class ChangeDuringResolutionTest extends TestCase
{
    /** @return iterable<string, array{bool}> */
    public static function modes(): iterable
    {
        yield 'not compiled' => [false];
        yield 'compiled' => [true];
    }

    #[Test]
    #[DataProvider('modes')]
    public function aValueGivenByAConstructorReachesWhatIsBuiltAfterIt(bool $compiled): void
    {
        $given = new CustomLogger();
        $container = self::container($compiled, static fn(Container $c) => $c->instance(LoggerInterface::class, $given));

        $graph = Resolve::typed($container, Graph::class);

        self::assertInstanceOf(FileLogger::class, $graph->before->logger, 'what was built keeps what it took');
        self::assertSame($given, $graph->after->logger);
        self::assertSame($given, $container->get(LoggerInterface::class));
        self::assertSame($graph, $container->get(Graph::class));
        self::assertSame($graph->after, $container->get(After::class));
    }

    #[Test]
    #[DataProvider('modes')]
    public function aServiceReplacedByAConstructorIsBuiltFromTheNewDefinition(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->replace(LoggerInterface::class, CustomLogger::class));

        $graph = Resolve::typed($container, Graph::class);

        self::assertInstanceOf(FileLogger::class, $graph->before->logger);
        self::assertInstanceOf(CustomLogger::class, $graph->after->logger);
        self::assertSame($graph->after->logger, $container->get(LoggerInterface::class));
    }

    /** @return iterable<string, array{Scope, bool}> */
    public static function lifetimes(): iterable
    {
        foreach (self::modes() as $mode => [$compiled]) {
            yield "transient, {$mode}" => [Scope::Transient, $compiled];
            yield "scoped, {$mode}" => [Scope::Scoped, $compiled];
        }
    }

    #[Test]
    #[DataProvider('lifetimes')]
    public function aServiceThatIsNotSharedIsReplacedByAConstructorToo(Scope $scope, bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->replace(LoggerInterface::class, CustomLogger::class), static function (Container $c) use ($scope): void {
            $c->register(new Binding(id: LoggerInterface::class, concrete: FileLogger::class, scope: $scope, scopeName: Scope::Scoped === $scope ? 'request' : null));

            foreach ([Before::class, Hooked::class, After::class, Graph::class] as $class) {
                $c->bind($class);
            }
        });
        $container->beginScope('request');

        $graph = Resolve::typed($container, Graph::class);

        self::assertInstanceOf(FileLogger::class, $graph->before->logger);
        self::assertInstanceOf(CustomLogger::class, $graph->after->logger);
    }

    #[Test]
    #[DataProvider('modes')]
    public function aDecoratorAddedByAConstructorWrapsWhatIsBuiltAfterIt(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->decorate(LoggerInterface::class, CachingLogger::class));

        $logger = Resolve::typed($container, LateGraph::class)->after->logger;

        self::assertInstanceOf(CachingLogger::class, $logger);
        self::assertInstanceOf(FileLogger::class, $logger->inner);
        self::assertSame($logger, $container->get(LoggerInterface::class));
    }

    /** @return iterable<string, array{Scope, bool, class-string|string}> */
    public static function decoratedWhileBuilt(): iterable
    {
        foreach ([Scope::Singleton, Scope::Scoped, Scope::Transient] as $scope) {
            foreach (['by itself' => LoggerInterface::class, 'through an alias' => 'alias', 'by a service' => Before::class] as $how => $asked) {
                yield "{$scope->name}, asked for {$how}" => [$scope, false, $asked];
                yield "{$scope->name}, decorated when compiling, asked for {$how}" => [$scope, true, $asked];
            }
        }
    }

    /**
     * The one added has the lower priority, so it goes inside the one known when compiling.
     *
     * @param class-string|string $asked
     */
    #[Test]
    #[DataProvider('decoratedWhileBuilt')]
    public function aDecoratorAddedToTheServiceUnderConstructionWrapsIt(Scope $scope, bool $already, string $asked): void
    {
        $wrapped = [];

        foreach ([false, true] as $compiled) {
            $changes = 0;
            $container = self::container($compiled, static function (Container $c) use (&$changes): void {
                0 === $changes++ && $c->decorate(LoggerInterface::class, CachingLogger::class);
            }, static function (Container $c) use ($scope, $already): void {
                $c->register(new Binding(id: LoggerInterface::class, concrete: HookedLogger::class, scope: $scope, scopeName: Scope::Scoped === $scope ? 'request' : null));
                $c->singleton(CacheInterface::class, MemoryCache::class);
                $c->bind('alias', LoggerInterface::class);
                $c->bind(Before::class);
                $already && $c->decorate(LoggerInterface::class, AuditLogger::class, 10);
            });
            $container->beginScope('request');
            $given = $container->get($asked);
            $logger = $given instanceof Before ? $given->logger : $given;
            $wrapped[] = [...self::layers($logger), Scope::Transient !== $scope && $logger === $container->get(LoggerInterface::class)];
        }

        $layers = [...$already ? [AuditLogger::class] : [], CachingLogger::class, HookedLogger::class];

        self::assertSame([...$layers, Scope::Transient !== $scope], $wrapped[0]);
        self::assertSame($wrapped[0], $wrapped[1], 'compiled');
    }

    /** @return iterable<string, array{class-string, class-string|null}> The service, and what a factory gives it at run time. */
    public static function whatRunsWhileAServiceIsBuilt(): iterable
    {
        yield 'a factory' => [After::class, LoggerInterface::class];
        yield 'a factory of something optional' => [NullableDependencies::class, MailerInterface::class];
        yield 'a compiled service with a method of its own' => [LateGraph::class, null];
        yield 'its own constructor' => [Alone::class, null];
    }

    /**
     * @param class-string      $service
     * @param class-string|null $given
     */
    #[Test]
    #[DataProvider('whatRunsWhileAServiceIsBuilt')]
    public function aDecoratorAddedByWhatRunsWhileAServiceIsBuiltWrapsIt(string $service, ?string $given): void
    {
        $configure = static function (Container $c) use ($given): void {
            LoggerInterface::class === $given || $c->singleton(LoggerInterface::class, FileLogger::class);

            // The larger graph has Hooked in place, and the other one calls its method.
            foreach ([Before::class, Hooked::class, After::class, Graph::class, LateGraph::class, NullableDependencies::class, Alone::class] as $class) {
                $c->singleton($class);
            }
        };
        $definitions = self::definitions(static function (Container $c) use ($configure): void {
            $configure($c);
            $c->bindings->has(LoggerInterface::class) || $c->singleton(LoggerInterface::class, static fn(): LoggerInterface => new FileLogger());
        });
        $plain = new Container();
        $configure($plain);

        foreach (['not compiled' => $plain, 'compiled' => Container::fromCompiled($definitions)] as $mode => $container) {
            $changes = 0;
            $change = static function () use (&$changes, $container, $service): void {
                0 === $changes++ && $container->decorate($service, Wrapped::class);
            };
            $container->instance(Hook::class, new Hook($change));
            null === $given || $container->singleton($given, static function () use ($change, $given): object {
                $change();

                return MailerInterface::class === $given ? new FirstMailer() : new FileLogger();
            });
            Alone::$whenBuilt = $change;

            try {
                $built = $container->get($service);
            } finally {
                Alone::$whenBuilt = null;
            }

            self::assertInstanceOf(Wrapped::class, $built, $mode);
            self::assertInstanceOf($service, $built->inner, $mode);
            self::assertSame($built, $container->get($service), $mode);
        }
    }

    /** @return list<class-string> outermost first */
    private static function layers(mixed $logger): array
    {
        \assert(\is_object($logger));

        return [$logger::class, ...$logger instanceof AuditLogger || $logger instanceof CachingLogger ? self::layers($logger->inner) : []];
    }

    #[Test]
    public function aBindingAddedByAConstructorTakesThePlaceOfTheCompiledOne(): void
    {
        $change = static fn(Container $c) => $c->singleton(LoggerInterface::class, CustomLogger::class);

        $graph = Resolve::typed(self::container(true, $change), Graph::class);
        $late = Resolve::typed(self::container(true, $change), LateGraph::class);

        self::assertInstanceOf(CustomLogger::class, $graph->after->logger);
        self::assertInstanceOf(CustomLogger::class, $late->after->logger);
    }

    #[Test]
    public function aBindingAddedAfterTheCompiledServiceWasBuiltTakesItsPlace(): void
    {
        $container = self::container(true, static fn() => null);
        $compiled = $container->get(LoggerInterface::class);

        $container->singleton(LoggerInterface::class, FileLogger::class);
        self::assertSame($compiled, $container->get(LoggerInterface::class), 'the same binding changes nothing');

        $container->replace(LoggerInterface::class, CustomLogger::class);
        self::assertInstanceOf(CustomLogger::class, $container->get(LoggerInterface::class));

        $other = self::container(true, static fn() => null);
        $other->get(LoggerInterface::class);
        $other->singleton(LoggerInterface::class, CustomLogger::class);
        self::assertInstanceOf(CustomLogger::class, $other->get(LoggerInterface::class));
    }

    #[Test]
    public function aDeferredProviderAddedByAConstructorIsLoadedByWhatIsBuiltAfterIt(): void
    {
        $provider = new class implements DeferredProvider {
            public function provides(): array
            {
                return [MailerInterface::class];
            }

            public function register(BindableContainer $container): void
            {
                $container->bind(MailerInterface::class, SmtpMailer::class);
            }

            public function boot(): void {}
        };
        $container = self::container(true, static fn(Container $c) => $c->addProvider($provider), static function (Container $c): void {
            self::configure($c);
            $c->singleton(CacheInterface::class, MemoryCache::class);
            $c->singleton(MailerInterface::class, FirstMailer::class);
            $c->singleton(MailedGraph::class);
        });

        self::assertInstanceOf(SmtpMailer::class, Resolve::typed($container, MailedGraph::class)->mailer);
    }

    #[Test]
    #[DataProvider('modes')]
    public function aServiceThatReplacesItselfIsNotTheOneKept(bool $compiled): void
    {
        $given = new CustomLogger();
        $configure = static function (Container $c): void {
            $c->singleton(LoggerInterface::class, HookedLogger::class);
            $c->singleton(Before::class);
        };
        $change = static fn(Container $c) => $c->instance(LoggerInterface::class, $given);

        $container = self::container($compiled, $change, $configure);
        self::assertInstanceOf(HookedLogger::class, $container->get(LoggerInterface::class), 'who asked gets what was built');
        self::assertSame($given, $container->get(LoggerInterface::class));

        $container = self::container($compiled, $change, $configure);
        self::assertInstanceOf(HookedLogger::class, Resolve::typed($container, Before::class)->logger);
        self::assertSame($given, $container->get(LoggerInterface::class));

        $container = self::container($compiled, static fn(Container $c) => $c->replace(LoggerInterface::class, CustomLogger::class), $configure);
        self::assertInstanceOf(HookedLogger::class, $container->get(LoggerInterface::class));
        self::assertInstanceOf(CustomLogger::class, $container->get(LoggerInterface::class));
    }

    /** With a dispatcher the container takes part from the start, and applies the decorators itself. */
    #[Test]
    #[DataProvider('modes')]
    public function aServiceThatReplacesItselfIsDecoratedForWhoAsked(bool $compiled): void
    {
        $given = new CustomLogger();
        $container = self::container($compiled, static fn(Container $c) => $c->instance(LoggerInterface::class, $given), static function (Container $c): void {
            $c->singleton(LoggerInterface::class, HookedLogger::class);
            $c->decorate(LoggerInterface::class, CachingLogger::class);
        }, new RecordingDispatcher());

        $logger = $container->get(LoggerInterface::class);

        self::assertInstanceOf(CachingLogger::class, $logger);
        self::assertInstanceOf(HookedLogger::class, $logger->inner);
        self::assertSame($given, $container->get(LoggerInterface::class));
    }

    /** The decorators known when compiling are in the generated code, which had begun without the container. */
    #[Test]
    public function aServiceUnderConstructionIsDecoratedOnce(): void
    {
        $container = self::container(true, static fn(Container $c) => $c->instance(CacheInterface::class, new MemoryCache()), static function (Container $c): void {
            $c->singleton(CacheInterface::class, MemoryCache::class);
            $c->singleton(LoggerInterface::class, HookedLogger::class);
            $c->decorate(LoggerInterface::class, CachingLogger::class);
            $c->decorate(LoggerInterface::class, AuditLogger::class, 10);
            $c->singleton(Before::class);
        });

        $logger = Resolve::typed($container, Before::class)->logger;

        self::assertInstanceOf(AuditLogger::class, $logger);
        self::assertInstanceOf(CachingLogger::class, $logger->inner);
        self::assertInstanceOf(HookedLogger::class, $logger->inner->inner);
        self::assertSame($logger, $container->get(LoggerInterface::class));
    }

    #[Test]
    #[DataProvider('modes')]
    public function aScopedServiceReplacedWhileItIsBuiltIsNotKeptInTheScope(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->replace(LoggerInterface::class, CustomLogger::class), static function (Container $c): void {
            $c->scoped(LoggerInterface::class, HookedLogger::class);
        });
        $container->replace(LoggerInterface::class, HookedLogger::class);
        $container->beginScope('request');

        $first = Resolve::typed($container, LoggerInterface::class);
        $second = Resolve::typed($container, LoggerInterface::class);

        self::assertInstanceOf(HookedLogger::class, $first);
        self::assertInstanceOf(CustomLogger::class, $second);
        self::assertSame($second, Resolve::typed($container, LoggerInterface::class));
    }

    #[Test]
    #[DataProvider('modes')]
    public function aTagAddedWhileAServiceIsBuiltDoesNotDropIt(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->tag(LoggerInterface::class, 'log'), static function (Container $c): void {
            $c->singleton(LoggerInterface::class, HookedLogger::class);
        });

        self::assertSame($container->get(LoggerInterface::class), $container->get(LoggerInterface::class));
        self::assertSame([$container->get(LoggerInterface::class)], $container->tagged('log'));
    }

    #[Test]
    #[DataProvider('modes')]
    public function aFailureAfterTheChangeStillNamesTheServiceThatFailed(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->instance(LoggerInterface::class, new CustomLogger()));

        try {
            $container->get(FailingGraph::class);
            self::fail('The constructor fails.');
        } catch (ContainerException $exception) {
            self::assertSame(FailsAfterHook::class, $exception->serviceId);
        }
    }

    #[Test]
    public function aFailureNamesAClassCompiledWithoutABinding(): void
    {
        $container = self::container(true, static fn() => null, static fn(Container $c) => $c->singleton(FailingGraph::class));

        try {
            $container->get(FailingGraph::class);
            self::fail('The constructor fails.');
        } catch (ContainerException $exception) {
            self::assertSame(FailsAfterHook::class, $exception->serviceId);
        }
    }

    #[Test]
    public function aFailureNamesAServiceWhoseIdIsANumber(): void
    {
        $container = self::container(true, static fn() => null, static fn(Container $c) => $c->singleton('404', FailsAfterHook::class));

        try {
            $container->get('404');
            self::fail('The constructor fails.');
        } catch (ContainerException $exception) {
            self::assertSame('404', $exception->serviceId);
        }
    }

    // ── Cycles that only a constructor closes ────────────────────────────

    #[Test]
    #[DataProvider('modes')]
    public function aCycleClosedByAConstructorIsFound(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->get(LateGraph::class));

        try {
            $container->get(LateGraph::class);
            self::fail('The cycle must be found.');
        } catch (CircularDependencyException $exception) {
            self::assertSame([LateGraph::class, Hooked::class, LateGraph::class], $exception->chain);
        }
    }

    /** Nothing asked for Hooked by its id before: a compiled service built it. */
    #[Test]
    #[DataProvider('modes')]
    public function aCycleBelowTheServiceAskedForIsFound(bool $compiled): void
    {
        $container = self::container($compiled, static fn(Container $c) => $c->get(Hooked::class));

        try {
            $container->get(LateGraph::class);
            self::fail('The cycle must be found.');
        } catch (CircularDependencyException $exception) {
            self::assertSame([LateGraph::class, Hooked::class, Hooked::class], $exception->chain);
        }
    }

    /**
     * The compiler sees that a constructor takes the container, and not that it takes something that has it.
     *
     * @return iterable<string, array{bool, class-string<Hooked>}>
     */
    public static function constructors(): iterable
    {
        foreach (self::modes() as $mode => [$compiled]) {
            yield "{$mode}, with the container" => [$compiled, Hooked::class];
            yield "{$mode}, with a locator" => [$compiled, HookedThroughLocator::class];
        }
    }

    /** @return iterable<string, array{bool, class-string<Hooked>, string, list<string>}> */
    public static function cyclesClosedOnce(): iterable
    {
        foreach (self::constructors() as $constructor => [$compiled, $hooked]) {
            yield "{$constructor}, by the first service" => [$compiled, $hooked, 'first', ['first', 'middle', Hooked::class, 'first']];
            yield "{$constructor}, by one below it" => [$compiled, $hooked, 'middle', ['first', 'middle', Hooked::class, 'middle']];
            yield "{$constructor}, by the one that asks" => [$compiled, $hooked, Hooked::class, ['first', 'middle', Hooked::class, Hooked::class]];
            yield "{$constructor}, by another that needs it" => [$compiled, $hooked, Graph::class, ['first', 'middle', Hooked::class, Graph::class, Hooked::class]];
        }
    }

    /**
     * A constructor that asks only once does not come round again, so a
     * cycle that is not refused where it closes builds a service twice.
     *
     * @param class-string<Hooked> $hooked
     * @param list<string>         $chain
     */
    #[Test]
    #[DataProvider('cyclesClosedOnce')]
    public function aCycleClosedOnceIsRefusedWhereItCloses(bool $compiled, string $hooked, string $asked, array $chain): void
    {
        $times = 0;
        $container = self::container($compiled, static function (Container $c) use ($asked, &$times): void {
            if (0 === $times++) {
                $c->get($asked);
            }
        }, self::configureThree($hooked));

        try {
            $container->get('first');
            self::fail('The cycle must be found.');
        } catch (CircularDependencyException $exception) {
            self::assertSame($chain, $exception->chain);
        }

        self::assertSame(1, $times);
    }

    /** @return iterable<string, array{bool, string, list<string>}> */
    public static function cyclesThroughAFactory(): iterable
    {
        foreach (self::modes() as $mode => [$compiled]) {
            yield "{$mode}, by the first service" => [$compiled, 'first', ['first', 'middle', 'given', 'first']];
            yield "{$mode}, by the one that asked for it" => [$compiled, 'middle', ['first', 'middle', 'given', 'middle']];
            yield "{$mode}, by another that needs it" => [$compiled, 'other', ['first', 'middle', 'given', 'other', 'middle']];
        }
    }

    /**
     * The compiler does not see what a factory asks for.
     *
     * @param list<string> $chain
     */
    #[Test]
    #[DataProvider('cyclesThroughAFactory')]
    public function aCycleThroughAFactoryIsRefusedWhereItCloses(bool $compiled, string $asked, array $chain): void
    {
        $times = 0;
        $container = self::given($compiled, static function (Container $c) use ($asked, &$times): mixed {
            return 0 === $times++ ? $c->get($asked) : null;
        });

        try {
            $container->get('first');
            self::fail('The cycle must be found.');
        } catch (CircularDependencyException $exception) {
            self::assertSame($chain, $exception->chain);
        }

        self::assertSame(1, $times);
    }

    /**
     * What waits for a factory is under construction for the factories below it too.
     *
     * @param \Closure(Container): void $inner Binds 'inner', which asks for something at run time as well.
     */
    #[Test]
    #[DataProvider('innerAskers')]
    public function aCycleThroughTwoFactoriesIsRefusedWhereItCloses(bool $compiled, \Closure $inner): void
    {
        $times = 0;
        $given = static fn(Container $c): mixed => $c->get('inner');
        $atRunTime = static function (Container $c) use (&$times): void {
            $again = static function (ContainerInterface $c) use (&$times): After {
                if (0 === $times++) {
                    $c->get('middle');
                }

                return new After(new FileLogger());
            };
            $c->singleton('given within', $again);
            $c->when(LateGraph::class)->needs(After::class)->give($again);
        };
        $container = self::given($compiled, $given, static function (Container $c) use ($inner, $atRunTime): void {
            $inner($c);
            $atRunTime($c);
        });

        if ($compiled) {
            $atRunTime($container);
        }

        try {
            $container->get('first');
            self::fail('The cycle must be found.');
        } catch (CircularDependencyException $exception) {
            self::assertSame(['first', 'middle', 'given', 'inner'], \array_slice(array: $exception->chain, offset: 0, length: 4));
            self::assertSame('middle', $exception->chain[\count($exception->chain) - 1]);
        }

        self::assertSame(1, $times);
    }

    /** @return iterable<string, array{bool, \Closure(Container): void}> */
    public static function innerAskers(): iterable
    {
        foreach (self::modes() as $mode => [$compiled]) {
            yield "{$mode}, one that needs a factory" => [$compiled, static fn(Container $c) => $c->singleton('inner', 'given within')];
            yield "{$mode}, one with a dependency that a closure chooses" => [$compiled, static fn(Container $c) => $c->singleton('inner', LateGraph::class)];
        }
    }

    /**
     * The first constructor waits for the second, so it is under construction for what the second asks for too.
     *
     * @param class-string<Hooked> $hooked
     */
    #[Test]
    #[DataProvider('constructors')]
    public function aCycleThroughTwoConstructorsIsRefusedWhereItCloses(bool $compiled, string $hooked): void
    {
        $times = 0;
        $container = self::container($compiled, static function (Container $c) use (&$times): void {
            match (++$times) {
                1 => $c->get(After::class),
                2 => $c->get('again'),
                default => null,
            };
        }, static function (Container $c) use ($hooked): void {
            $c->singleton(LoggerInterface::class, HookedLogger::class);
            $c->singleton('outer', $hooked);
            $c->singleton('again', 'outer');
            $c->singleton(After::class);
        });

        try {
            $container->get('outer');
            self::fail('The cycle must be found.');
        } catch (CircularDependencyException $exception) {
            self::assertSame(['outer', After::class, LoggerInterface::class, 'again', 'outer'], $exception->chain);
        }

        self::assertSame(2, $times);
    }

    /**
     * A constructor that survives a refusal is still under construction.
     *
     * @param class-string<Hooked> $hooked
     */
    #[Test]
    #[DataProvider('constructors')]
    public function aConstructorThatGoesOnIsRefusedAgain(bool $compiled, string $hooked): void
    {
        $refused = [];
        $container = self::container($compiled, static function (Container $c) use (&$refused): void {
            foreach ([Graph::class, 'middle', Hooked::class, 'first'] as $id) {
                try {
                    $c->get($id);
                } catch (DependencyInjectionException $exception) {
                    $refused[] = [$id, $exception->getCode()];
                }
            }
        }, self::configureThree($hooked));

        $container->get('first');

        self::assertSame([[Graph::class, 3150], ['middle', 3150], [Hooked::class, 3150], ['first', 3150]], $refused);
    }

    /** What cannot need a service under construction is built as directly as the first one: the call stack shows it. */
    #[Test]
    public function whatIsAskedForFromWithinIsBuiltWithoutTheContainer(): void
    {
        $gets = [];
        $asks = static function (Container $c, string $id) use (&$gets): mixed {
            $gets[] = \count(array_filter(debug_backtrace(), static fn(array $frame): bool => Container::class === ($frame['class'] ?? null) && 'get' === $frame['function']));

            return 1 === \count($gets) ? $c->get($id) : null;
        };
        $hooked = static fn(Container $c) => $asks($c, After::class);
        $constructor = self::container(true, $hooked, static function (Container $c): void {
            $c->singleton(LoggerInterface::class, HookedLogger::class);
            $c->singleton(Hooked::class);
            $c->singleton(After::class);
            $c->singleton(LateGraph::class);
        });
        $constructor->get(LateGraph::class);

        self::assertSame([1, 2], $gets);

        $gets = [];
        $factory = self::given(true, static fn(Container $c): mixed => $asks($c, LateGraph::class));
        $factory->instance(Hook::class, new Hook($hooked));
        $factory->get('first');

        self::assertSame([2, 3], $gets);
    }

    #[Test]
    #[DataProvider('modes')]
    public function aContainerWorksAfterACycleOrAFailure(bool $compiled): void
    {
        $asked = 0;
        $container = self::container($compiled, static function (Container $c) use (&$asked): void {
            if (0 === $asked++) {
                $c->get(LateGraph::class);
            }
        });

        try {
            $container->get(LateGraph::class);
            self::fail('The cycle must be found.');
        } catch (CircularDependencyException) {
            self::assertSame($container->get(LateGraph::class), $container->get(LateGraph::class));
        }
    }

    /** One that fails does not say that it has ended, and the next may not say who it is. */
    #[Test]
    #[DataProvider('modes')]
    public function aConstructorThatFailedIsNotTheOneThatAsksNext(bool $compiled): void
    {
        $times = 0;
        $container = self::container($compiled, static function (Container $c) use (&$times): void {
            if (1 === $times++) {
                $c->get(Graph::class);
            }
        }, self::configureThree(HookedThroughLocator::class));

        try {
            $container->get(FailsAfterHook::class);
            self::fail('The constructor fails.');
        } catch (ContainerException) {
            $this->expectException(CircularDependencyException::class);
            $this->expectExceptionMessage(implode(' → ', [LateGraph::class, Hooked::class, Graph::class, Hooked::class]));

            $container->get(LateGraph::class);
        }
    }

    /** @return iterable<string, array{\Closure(Container, \Closure(Container): void): mixed, bool}> */
    public static function askers(): iterable
    {
        yield 'a constructor that takes the container' => [
            static fn(Container $c, \Closure $ask) => $c->instance(Hook::class, new Hook($ask)),
            false,
        ];
        yield 'a constructor built by reflection' => [
            static function (Container $c, \Closure $ask): void {
                $c->instance(Hook::class, new Hook(static fn() => null));
                $c->when(Hooked::class)->needs(Hook::class)->give(static fn(): Hook => new Hook($ask));
            },
            false,
        ];
        yield 'a factory' => [
            static fn(Container $c, \Closure $ask) => $c->singleton(Hook::class, static function (Container $c) use ($ask): Hook {
                $ask($c);

                return new Hook(static fn() => null);
            }),
            false,
        ];
        yield 'a constructor that takes something that has the container' => [
            static function (Container $c, \Closure $ask): void {
                $c->instance(Hook::class, new Hook($ask));
                $c->replace(Hooked::class, HookedThroughLocator::class);
            },
            true,
        ];
    }

    /**
     * To look for a cycle in the call stack costs more than to build ten services. Who says that it asks does not pay
     * for it when what it asks for needs nothing that is under construction. The only sign of it is the reader.
     *
     * @param \Closure(Container, \Closure(Container): void): mixed $asker
     */
    #[Test]
    #[DataProvider('askers')]
    public function theCallStackIsReadOnlyWhenNobodySaidWhoAsks(\Closure $asker, bool $isRead): void
    {
        $asked = [];
        $ask = static function (Container $c) use (&$asked): void {
            if ([] === $asked) {
                // The first one asks too, and has ended when the second question is made.
                $asked = [$c->get(ReadsContainer::class), $c->get(After::class)];
            }
        };
        $container = Compile::container(static function (Container $c) use ($asker, $ask): void {
            self::configure($c);
            $c->singleton(ReadsContainer::class);
            $asker($c, $ask);
        });
        $asker($container, $ask);

        $graph = Resolve::typed($container, LateGraph::class);

        self::assertSame([$container->get(ReadsContainer::class), $graph->after], $asked);
        self::assertSame($isRead, null !== new \ReflectionProperty($container, 'stack')->getValue($container));
    }

    #[Test]
    public function whatAConstructorAsksForIsSharedWithTheGraph(): void
    {
        $asked = null;
        $container = self::container(true, static function (Container $c) use (&$asked): void {
            $asked = $c->get(After::class);
        });

        $after = Resolve::typed($container, LateGraph::class)->after;

        self::assertSame($after, $asked);
    }

    /** Definitions have no state, so two containers may share them. */
    #[Test]
    public function aContainerInsideAnotherIsNotACycle(): void
    {
        $definitions = self::definitions(self::configure(...));
        $inner = Container::fromCompiled($definitions);
        $inner->instance(Hook::class, new Hook(static fn() => null));
        $outer = Container::fromCompiled($definitions);
        $outer->instance(Hook::class, new Hook(static fn() => $inner->get(LateGraph::class)));

        self::assertNotSame($outer->get(LateGraph::class), $inner->get(LateGraph::class));
    }

    // ── Containers ───────────────────────────────────────────────────────

    /**
     * @param \Closure(Container): mixed      $change
     * @param (\Closure(Container): void)|null $configure
     */
    private static function container(bool $compiled, \Closure $change, ?\Closure $configure = null, ?EventDispatcherInterface $events = null): Container
    {
        $configure ??= self::configure(...);

        if ($compiled) {
            $container = Container::fromCompiled(self::definitions($configure), $events);
        } else {
            $container = new Container($events);
            $configure($container);
        }

        $container->instance(Hook::class, new Hook($change));

        return $container;
    }

    /** @param \Closure(Container): void $configure */
    private static function definitions(\Closure $configure): CompiledDefinitions
    {
        $source = new Container();
        $source->instance(Hook::class, new Hook(static fn() => null));
        $configure($source);

        return Compile::definitions($source);
    }

    /**
     * @param class-string<Hooked> $hooked
     *
     * @return \Closure(Container): void
     */
    private static function configureThree(string $hooked): \Closure
    {
        return static function (Container $container) use ($hooked): void {
            self::configure($container);
            $container->replace(Hooked::class, $hooked);
            $container->singleton('first', 'middle');
            $container->singleton('middle', LateGraph::class);
        };
    }

    /**
     * Two compiled services, 'first' and 'middle', above one that a factory gives at run time.
     *
     * @param \Closure(Container): mixed      $factory
     * @param (\Closure(Container): void)|null $more
     */
    private static function given(bool $compiled, \Closure $factory, ?\Closure $more = null): Container
    {
        $container = self::container($compiled, static fn() => null, static function (Container $c) use ($factory, $more): void {
            self::configure($c);
            null === $more || $more($c);
            $c->singleton('first', 'middle');
            $c->singleton('middle', 'given');
            $c->singleton('other', 'middle');
            $c->singleton('given', $factory);
        });

        if ($compiled) {
            $container->singleton('given', $factory);
        }

        return $container;
    }

    private static function configure(Container $container): void
    {
        $container->singleton(LoggerInterface::class, FileLogger::class);

        foreach ([Before::class, Hooked::class, After::class, Graph::class, LateGraph::class, FailsAfterHook::class, FailingGraph::class] as $class) {
            $container->singleton($class);
        }
    }
}
