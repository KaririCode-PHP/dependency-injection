<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\RecordingDispatcher;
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
    /** @return iterable<string, array{int}> */
    public static function seeds(): iterable
    {
        for ($seed = 1; $seed <= 120; $seed++) {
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
}
