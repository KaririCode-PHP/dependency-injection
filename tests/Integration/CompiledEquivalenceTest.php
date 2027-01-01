<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\RecordingDispatcher;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithDefaults;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Support\Compile;
use KaririCode\DependencyInjection\Tests\Support\RandomGraph;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Compiled or not, a container builds the same objects in the same order from
 * the same arguments, and fails in the same words, whatever the constructors
 * do to it meanwhile (ADR-013, ADR-015).
 */
final class CompiledEquivalenceTest extends TestCase
{
    /**
     * The last four tell of what few graphs have: factories below factories,
     * and marks below marks. A defect may need thousands of graphs to show:
     * GRAPHS=10000-16999 in the environment draws those in place of these.
     *
     * @return iterable<string, array{int}>
     */
    public static function seeds(): iterable
    {
        $range = array_map(\intval(...), explode('-', (string) getenv('GRAPHS')));

        foreach (2 === \count($range) ? range($range[0], $range[1]) : [...range(1, 120), 447, 500, 558, 617] as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    #[Test]
    public function aRandomGraphHasOneStory(int $seed): void
    {
        $graph = new RandomGraph($seed);
        $expected = $graph->story($graph->register(new Container()));
        $definitions = Compile::definitions($graph->register(new Container()));
        $changed = $graph->give(Container::fromCompiled($definitions));
        $changed->decorate('nobody', AuditLogger::class);
        $insideFiber = [];
        new \Fiber(static function () use (&$insideFiber, $graph, $definitions): void {
            $insideFiber = $graph->story($graph->give(Container::fromCompiled($definitions)));
        })->start();

        $stories = [
            'services that build each other' => $graph->story($graph->give(Container::fromCompiled($definitions))),
            'the container takes part' => $graph->story($changed),
            'with events' => $graph->story($graph->give(Container::fromCompiled($definitions, new RecordingDispatcher()))),
            'inside a Fiber' => $insideFiber,
        ];

        foreach ($stories as $mode => $story) {
            self::assertSame($expected, $story, $mode);
        }
    }

    /** @return iterable<string, array{\Closure(Container): mixed, string}> what the application does after the container exists, and the id it makes */
    public static function made(): iterable
    {
        $nothing = static fn(Container $container): null => null;

        yield 'an interface' => [$nothing, LoggerInterface::class];
        yield 'an alias' => [$nothing, 'log'];
        yield 'a class bound to another' => [$nothing, SimpleService::class];
        yield 'an id bound to itself' => [$nothing, FileLogger::class];
        yield 'a class that nothing binds' => [$nothing, MemoryCache::class];
        yield 'an id that nothing knows' => [$nothing, 'nothing'];
        yield 'an id that was replaced' => [static fn(Container $container) => $container->replace(LoggerInterface::class, CustomLogger::class), 'log'];
        yield 'an id that a factory took' => [static fn(Container $container) => $container->replace(LoggerInterface::class, static fn(): FileLogger => new FileLogger()), 'log'];
        yield 'an id with a value' => [static fn(Container $container) => $container->instance(LoggerInterface::class, new CustomLogger()), LoggerInterface::class];
        yield 'a value that nothing was compiled for' => [static fn(Container $container) => $container->instance('settings', []), 'settings'];
        yield 'an alias that was bound to another id' => [static fn(Container $container) => $container->replace('log', SimpleService::class), 'log'];
    }

    /** @param \Closure(Container): mixed $change */
    #[DataProvider('made')]
    #[Test]
    public function makeGivesTheSameClassOrTheSameFailure(\Closure $change, string $id): void
    {
        $configure = static function (Container $container): void {
            $container->singleton(LoggerInterface::class, FileLogger::class);
            $container->bind('log', LoggerInterface::class);
            $container->bind(SimpleService::class, ServiceWithDefaults::class);
            $container->singleton(FileLogger::class);
        };
        $source = new Container();
        $configure($source);
        $results = [];

        foreach ([$source, Compile::container($configure)] as $container) {
            $change($container);

            try {
                $results[] = get_debug_type($container->make($id));
            } catch (DependencyInjectionException $exception) {
                $results[] = $exception->getMessage();
            }
        }

        self::assertSame($results[0], $results[1]);
    }
}
