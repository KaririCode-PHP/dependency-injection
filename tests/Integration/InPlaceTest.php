<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\DependencyInjection\Core\Binding\BindingRegistry;
use KaririCode\DependencyInjection\Core\Compiler\CompiledBindings;
use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\CompiledTables;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Compiler\ResolutionContext;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Core\Scope\ScopeRegistry;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\ExplodingService;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\RecordingDispatcher;
use KaririCode\DependencyInjection\Tests\Fixture\RedisCache;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\After;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Before;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Graph;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Hook;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\Hooked;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\HookedDecorator;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\HookedLogger;
use KaririCode\DependencyInjection\Tests\Fixture\Reentrant\LateGraph;
use KaririCode\DependencyInjection\Tests\Support\Compile;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A compiled service is built inside the method of the one that needs it.
 * Nothing but the time it takes tells it from one built by a call (ADR-015).
 */
final class InPlaceTest extends TestCase
{
    #[Test]
    public function aServiceIsWrittenInPlaceOnce(): void
    {
        $code = $this->generated(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);

            foreach ([Before::class, Hooked::class, After::class, Graph::class, LateGraph::class] as $class) {
                $c->singleton($class);
            }
        });

        // In place and in a method of its own; the other graph calls it.
        self::assertSame(2, substr_count($code, 'new \\' . After::class . '('));
        self::assertSame(2, substr_count($code, '->construct(\\' . Hooked::class . '::class'));
        self::assertSame(1, substr_count($code, 'new \\' . Graph::class . '('));
        self::assertStringContainsString('$s[' . var_export(After::class, true) . '] ?? $this->service', $code);
    }

    /** The names put the smaller graph first. */
    #[Test]
    public function theLargestGraphHoldsWhatOthersNeedToo(): void
    {
        $code = $this->generated(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->bind('1 of the two graphs, with an After', LateGraph::class);
            $c->singleton('2, with a Before as well', Graph::class);

            foreach ([Before::class, Hooked::class, After::class] as $class) {
                $c->singleton($class);
            }
        });

        // The code of each service, in the order of the ids.
        [, $smaller, $larger] = explode('private function service', $code);

        self::assertSame([0, 0], [substr_count($smaller, 'new \\' . After::class), substr_count($smaller, '->construct(\\' . Hooked::class)]);
        self::assertSame([1, 1], [substr_count($larger, 'new \\' . After::class), substr_count($larger, '->construct(\\' . Hooked::class)]);
    }

    #[Test]
    public function theGeneratedCodeReadsAsTheGraphIs(): void
    {
        $code = $this->generated(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);

            foreach ([Before::class, Hooked::class, After::class] as $class) {
                $c->singleton($class);
            }

            $c->bind(Graph::class);
        });
        $method = <<<'PHP'
                /** @param ResolutionContext $c */
                private function service3($c, &$s): mixed
                {
                    $service = new \Graph(
                        $s['Before'] ??= new \Before(
                            $s['LoggerInterface'] ??= new \FileLogger(),
                        ),
                        $s['Hooked'] ??= (null !== ($t = $c->construct(\Hooked::class, [$s['Container'] ?? $c->get('Container', "\x01", self::NEEDS), $s['Hook'] ?? $c->get('Hook', "\x01", self::NEEDS)], "\x01", self::NEEDS)) && $c->direct ? $t : $c->finish('Hooked', $t)),
                        $s['After'] ??= new \After(
                            $s['LoggerInterface'] ??= new \FileLogger(),
                        ),
                    );

                    return $c->direct ? $service : $c->decorate('Graph', $service);
                }
            PHP;

        self::assertStringContainsString($method, (string) preg_replace('/KaririCode(\\\\+\w+)+\\\\+(?=\w)/', '', $code));
    }

    /** After a constructor that may have changed the container, it is asked again; after one that only promotes, it is not. */
    #[Test]
    public function whatIsNotSharedAsksTheContextOnlyWhenCodeMayHaveRun(): void
    {
        $code = $this->generated(static function (Container $c): void {
            $c->bind(LoggerInterface::class, FileLogger::class);

            foreach ([Before::class, Hooked::class, After::class, Graph::class] as $class) {
                $c->bind($class);
            }
        });

        self::assertStringContainsString('($c->direct ? new \\' . Before::class . "(\n                new \\" . FileLogger::class . '(),', $code);
        self::assertStringContainsString('($c->direct ? (null !== ($t = $c->construct(\\' . Hooked::class, $code);
    }

    #[Test]
    public function aClassThatNeedsNothingIsWrittenWhereverItIsNeeded(): void
    {
        $code = $this->generated(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->singleton(Before::class);
            $c->singleton(After::class);
        });

        self::assertSame(3, substr_count($code, 'new \\' . FileLogger::class . '('));
    }

    /** The error comes from the line of the construction, not from a constructor. */
    #[Test]
    public function aClassThatIsGoneNamesTheServiceItWasWrittenFor(): void
    {
        $code = $this->generated(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->singleton(After::class);
        });
        $container = Container::fromCompiled($this->loaded(str_replace('new \\' . FileLogger::class . '(', 'new \\Gone(', $code)));

        $this->expectException(ContainerException::class);
        $this->expectExceptionMessageMatches('/Failed to resolve .*LoggerInterface/');

        $container->get(After::class);
    }

    #[Test]
    public function aGraphDeeperThanAMethodNestsIsBuiltAndNamed(): void
    {
        $container = Compile::container(static function (Container $c): void {
            for ($depth = 0; $depth < 40; $depth++) {
                $c->singleton("level {$depth}", 'level ' . ($depth + 1));
            }

            $c->singleton('level 40', ExplodingService::class);
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->singleton('logger', LoggerInterface::class);
        });

        self::assertSame($container->get(LoggerInterface::class), $container->get('logger'));
        $this->expectExceptionMessage("Failed to resolve 'level 40'");

        $container->get('level 0');
    }

    /** Ids are part of the generated code, where their quotes, line breaks and NUL bytes must change nothing. */
    #[Test]
    public function anIdMayHoldAnything(): void
    {
        $ids = ["it's", "two\nlines", "a\0[b", '%places%', '%methods%', '\\', '42', "last\n]"];
        $container = Compile::container(static function (Container $c) use ($ids): void {
            foreach ($ids as $position => $id) {
                $c->singleton($id, $ids[$position + 1] ?? ExplodingService::class);
            }
        });

        $this->expectExceptionMessage("Failed to resolve 'last\\n]'");

        $container->get($ids[0]);
    }

    #[DataProvider('modes')]
    #[Test]
    public function aServiceThatIsNotSharedIsDecoratedWhenItsConstructorAsksForIt(bool $compiled): void
    {
        $configure = static function (Container $c): void {
            $c->instance(Hook::class, new Hook(static fn(Container $c) => $c->decorate(LoggerInterface::class, CachingLogger::class)));
            $c->bind(LoggerInterface::class, HookedLogger::class);
            $c->singleton(After::class);
        };
        $container = $compiled ? Compile::container($configure) : new Container();
        $configure($container);

        self::assertInstanceOf(CachingLogger::class, Resolve::typed($container, After::class)->logger);
    }

    /** On one line stand an alias, the service it stands for and the call that decorates the alias. */
    #[DataProvider('modes')]
    #[Test]
    public function aDecoratorMayAskForWhatItDecorates(bool $compiled): void
    {
        $times = 0;
        $hook = static function (Container $c) use (&$times): void {
            match (++$times) {
                1 => $c->decorate(LoggerInterface::class, HookedDecorator::class),
                2 => $c->get('logger'),
                default => null,
            };
        };
        $configure = static function (Container $c) use ($hook): void {
            $c->instance(Hook::class, new Hook($hook));
            $c->bind('logger', HookedLogger::class);
            $c->bind(LoggerInterface::class, 'logger');
            $c->singleton(After::class);
        };
        $container = $compiled ? Compile::container($configure) : new Container();
        $configure($container);

        self::assertInstanceOf(HookedDecorator::class, Resolve::typed($container, After::class)->logger);
        self::assertSame(3, $times);
    }

    /** When the decorator of an alias is built, what the alias stands for is ready: needing another one is no cycle. */
    #[DataProvider('modes')]
    #[Test]
    public function aDecoratorOfAnAliasMayNeedWhatTheAliasStandsFor(bool $compiled): void
    {
        $container = self::configured($compiled, static function (Container $c): void {
            $c->bind('logger', FileLogger::class);
            $c->bind(LoggerInterface::class, 'logger');
            $c->bind(CacheInterface::class, RedisCache::class);
            $c->when(RedisCache::class)->needs(LoggerInterface::class)->give('logger');
            $c->decorate(LoggerInterface::class, AuditLogger::class);
        });

        $logger = Resolve::typed($container, AuditLogger::class, LoggerInterface::class);

        self::assertInstanceOf(FileLogger::class, $logger->inner);
        self::assertInstanceOf(RedisCache::class, $logger->cache);
        self::assertInstanceOf(FileLogger::class, $logger->cache->logger);
        self::assertNotSame($logger->inner, $logger->cache->logger);
    }

    #[DataProvider('modes')]
    #[Test]
    public function aDecoratorOfAnAliasThatFailsNamesTheAlias(bool $compiled): void
    {
        $container = self::configured($compiled, static function (Container $c): void {
            $c->instance(Hook::class, new Hook(static fn() => null));
            $c->bind('logger', FileLogger::class);
            $c->bind(LoggerInterface::class, 'logger');
            $c->decorate(LoggerInterface::class, HookedDecorator::class);
            $c->singleton(After::class);
        });
        $container->instance(Hook::class, new Hook(static fn() => throw new \LogicException('on purpose')));

        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage("Failed to resolve '" . LoggerInterface::class . "'");

        $container->get(After::class);
    }

    /** The only sign of the direct path is the call stack: it is there for its speed. */
    #[Test]
    public function compiledServicesAreBuiltWithoutTheContainer(): void
    {
        $asked = [];
        $failing = true;
        $hook = static function () use (&$asked, &$failing): void {
            $asked[] = \count(array_filter(debug_backtrace(), static fn(array $frame): bool => Container::class === ($frame['class'] ?? null) && 'get' === $frame['function']));

            if ($failing) {
                $failing = false;

                throw new \LogicException('the first time');
            }
        };
        $container = Compile::container(static function (Container $c): void {
            $c->instance(Hook::class, new Hook(static fn() => null));
            $c->singleton(LoggerInterface::class, FileLogger::class);

            foreach ([Hooked::class, After::class, LateGraph::class] as $class) {
                $c->singleton($class);
            }
        });
        $container->instance(Hook::class, new Hook($hook));

        try {
            $container->get(LateGraph::class);
            self::fail('The constructor should have failed.');
        } catch (ContainerException $exception) {
            self::assertStringContainsString("Failed to resolve '" . Hooked::class . "'", $exception->getMessage());
        }

        $container->get(LateGraph::class);

        self::assertSame([1, 1], $asked);
    }

    #[DataProvider('modes')]
    #[Test]
    public function theChainOfACycleNamesWhatIsWrittenInPlace(bool $compiled): void
    {
        $configure = static function (Container $c): void {
            $c->instance(Hook::class, new Hook(static fn(Container $c) => $c->get('b')));
            $c->singleton('a', 'b');
            $c->singleton('b', 'c');
            $c->singleton('c', 'd');
            $c->singleton('d', HookedLogger::class);
        };
        $container = $compiled ? Compile::container($configure) : new Container();
        $configure($container);

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('a → b → c → d → b.');

        $container->get('a');
    }

    /** What a request loads costs more, outside a long-running process, than what it builds. */
    #[Test]
    public function aRequestLoadsOnlyWhatACompiledContainerUses(): void
    {
        $path = sys_get_temp_dir() . '/' . bin2hex(random_bytes(6)) . '.php';
        file_put_contents($path, $this->generated(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->singleton(After::class);
        }));
        $request = \sprintf(
            'require %s; require %s; KaririCode\DependencyInjection\Core\Container::fromCompiled(new Generated\Services())->get(%s);'
            . 'echo implode(" ", array_filter([...get_declared_classes(), ...get_declared_interfaces()], static fn($c) => str_contains($c, "DependencyInjection\\Core")));',
            var_export(\dirname(__DIR__, 2) . '/vendor/autoload.php', true),
            var_export($path, true),
            var_export(After::class, true),
        );
        $loaded = explode(' ', (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($request)));
        unlink($path);
        sort($loaded);

        self::assertSame([
            BindingRegistry::class,
            CompiledBindings::class,
            CompiledDefinitions::class,
            CompiledTables::class,
            ResolutionContext::class,
            Container::class,
            ScopeRegistry::class,
        ], $loaded);
    }

    /** An alias and what it stands for may be written on one line. */
    #[Test]
    public function theChainOfACycleHoldsWhenTheContainerTakesPart(): void
    {
        $configure = static function (Container $c): void {
            $c->singleton('a', 'b');
            $c->singleton('b', 'c');
            $c->singleton('c', HookedLogger::class);
        };
        $container = Compile::container(static function (Container $c) use ($configure): void {
            $c->instance(Hook::class, new Hook(static fn() => null));
            $configure($c);
        }, new RecordingDispatcher());
        $container->instance(Hook::class, new Hook(static fn(Container $c) => $c->get('c')));

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('a → b → c → c.');

        $container->get('a');
    }

    /** The ninth service that asks at run time has its bit in a second byte. */
    #[Test]
    public function theCompilerTellsWhichServicesNeedOneThatAsksAtRunTime(): void
    {
        $code = $this->generated(static function (Container $c): void {
            foreach (range(1, 9) as $number) {
                $c->singleton("given {$number}", static fn() => null);
                $c->singleton("asks {$number}", "given {$number}");
            }

            $c->singleton('above', 'asks 9');
            $c->singleton('apart', FileLogger::class);
        });
        $needs = <<<'PHP'
                private const array NEEDS = [
                    'above' => "\x01",
                    'asks 1' => "\x02",
                    'asks 2' => "\x04",
                    'asks 3' => "\x08",
                    'asks 4' => "\x10",
                    'asks 5' => "\x20",
                    'asks 6' => "\x40",
                    'asks 7' => "\x80",
                    'asks 8' => "\x00\x01",
                    'asks 9' => "\x01",
                ];
            PHP;

        self::assertStringContainsString($needs, $code);
        self::assertStringContainsString('$c->get(\'given 8\', "\x00\x01", self::NEEDS)', $code);
    }

    // ── Classes that earlier releases generated ──────────────────────────

    /** @return iterable<string, array{string}> */
    public static function releases(): iterable
    {
        yield '5.2.0' => ['5.2.0'];
        yield '5.3.0' => ['5.3.0'];
        yield '5.4.1' => ['5.4.1'];
    }

    #[DataProvider('releases')]
    #[Test]
    public function aClassThatAnEarlierReleaseGeneratedHearsAChange(string $release): void
    {
        $container = $this->earlier($release, static fn(Container $c) => $c->instance(LoggerInterface::class, new CustomLogger()));

        self::assertInstanceOf(CustomLogger::class, Resolve::typed($container, LateGraph::class)->after->logger);
        self::assertSame(Resolve::typed($container, LateGraph::class)->after, $container->get(After::class));
    }

    #[DataProvider('releases')]
    #[Test]
    public function aClassThatAnEarlierReleaseGeneratedRefusesACycle(string $release): void
    {
        $times = 0;
        $container = $this->earlier($release, static function (Container $c) use (&$times): void {
            if (0 === $times++) {
                $c->get(Hooked::class);
            }
        });

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage(implode(' → ', [LateGraph::class, Hooked::class, Hooked::class]));

        $container->get(LateGraph::class);
    }

    #[DataProvider('releases')]
    #[Test]
    public function aClassThatAnEarlierReleaseGeneratedRefusesACycleThroughAFactory(string $release): void
    {
        $times = 0;
        $container = Container::fromCompiled($this->loaded((string) file_get_contents(\dirname(__DIR__) . "/Fixture/services-of-{$release}.php.txt")));
        $container->singleton(Hook::class, static function (Container $c) use (&$times): Hook {
            if (0 === $times++) {
                $c->get(Hooked::class);
            }

            return new Hook(static fn() => null);
        });

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage(implode(' → ', [LateGraph::class, Hooked::class, Hook::class, Hooked::class]));

        $container->get(LateGraph::class);
    }

    #[DataProvider('releases')]
    #[Test]
    public function aClassThatAnEarlierReleaseGeneratedNamesWhatFailed(string $release): void
    {
        $container = $this->earlier($release, static fn() => throw new \LogicException('on purpose'));

        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage("Failed to resolve '" . Hooked::class . "'");

        $container->get(LateGraph::class);
    }

    /** It has no table, so its bindings say what to build. */
    #[DataProvider('releases')]
    #[Test]
    public function makeBuildsFromAClassThatAnEarlierReleaseGenerated(string $release): void
    {
        $container = $this->earlier($release, static fn(): null => null);

        self::assertInstanceOf(FileLogger::class, $container->make(LoggerInterface::class));
        self::assertNotSame($container->make(After::class), $container->make(After::class));
    }

    /** @return iterable<string, array{bool}> */
    public static function modes(): iterable
    {
        yield 'not compiled' => [false];
        yield 'compiled' => [true];
    }

    /** @param \Closure(Container): void $configure What the compiler knows all of. */
    private static function configured(bool $compiled, \Closure $configure): Container
    {
        if ($compiled) {
            return Compile::container($configure);
        }

        $container = new Container();
        $configure($container);

        return $container;
    }

    /** @param \Closure(Container): mixed $change */
    private function earlier(string $release, \Closure $change): Container
    {
        $container = Container::fromCompiled($this->loaded((string) file_get_contents(\dirname(__DIR__) . "/Fixture/services-of-{$release}.php.txt")));
        $container->instance(Hook::class, new Hook($change));

        return $container;
    }

    /** @param \Closure(Container): void $configure */
    private function generated(\Closure $configure): string
    {
        $source = new Container();
        $source->instance(Hook::class, new Hook(static fn() => null));
        $configure($source);

        return new ContainerCompiler()->generate(source: $source->freeze(), className: 'Services', namespace: 'Generated');
    }

    /** Loads generated code under a name of its own. */
    private function loaded(string $code): CompiledDefinitions
    {
        $class = 'Loaded' . bin2hex(random_bytes(6));
        $path = sys_get_temp_dir() . "/{$class}.php";
        file_put_contents($path, preg_replace(['/^namespace .*;$/m', '/^final class \w+/m'], ['namespace Generated;', "final class {$class}"], $code));
        require $path;
        unlink($path);

        $fqcn = "Generated\\{$class}";
        $definitions = new $fqcn();
        self::assertInstanceOf(CompiledDefinitions::class, $definitions);

        return $definitions;
    }
}
