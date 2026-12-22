<?php

declare(strict_types=1);

/**
 * Container competition: one process per engine, scenario and round.
 *
 *   composer install --working-dir=benchmarks/competition
 *   php benchmarks/competition/run.php [--rounds=5] [--only="Name;Name"] [--json=FILE]
 *
 * KDI_PACKAGE=DIR measures another checkout of this package, such as the last
 * release.
 *
 * The order of the engines rotates on every round, and the table keeps the
 * fastest sample of each: noise on a shared machine only adds time. Results
 * hold for one machine and one set of versions; compare columns, not runs.
 */

namespace Bench;

require (getenv('KDI_PACKAGE') ?: dirname(__DIR__, 2)) . '/vendor/autoload.php';
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/graph.php';
require __DIR__ . '/engines.php';

const SCENARIOS = [
    'request' => 'boot the container and build the 60 shared services',
    'shared' => 'ask for a shared service that already exists',
    'fresh' => 'build one object with three shared dependencies',
    'chain' => 'build a chain of ten objects, none shared',
];
const SAMPLES = 7;
const SAMPLE_NS = 40_000_000;

/** One sample per line, in nanoseconds per operation; nothing when the package lacks the lifetime. */
function measure(string $name, string $scenario): void
{
    $directory = sys_get_temp_dir() . '/kdi-competition-' . getmypid();
    mkdir($directory);
    writeClasses($directory . '/classes.php');
    require $directory . '/classes.php';
    $engine = engines()[$name]['engine'];
    $engine->prepare($directory);
    $root = 'Bench\\Service' . (SERVICES - 1);
    $container = $engine->boot();
    $engine->get($container, $root);

    if ($scenario === 'chain' && $engine->fresh($container, 'Bench\\Link9') === null) {
        return;
    }

    $operation = match ($scenario) {
        'request' => static fn(): object => $engine->get($engine->boot(), $root),
        'shared' => static fn(): object => $engine->get($container, $root),
        'fresh' => static fn(): ?object => $engine->fresh($container, 'Bench\\Fresh'),
        'chain' => static fn(): ?object => $engine->fresh($container, 'Bench\\Link9'),
    };
    $time = static function (int $times) use ($operation): int {
        $start = hrtime(true);

        for ($i = 0; $i < $times; $i++) {
            $operation();
        }

        return hrtime(true) - $start;
    };
    $time(50);
    $times = max(10, (int) (SAMPLE_NS / max(1, $time(200) / 200)));

    for ($sample = 0; $sample < SAMPLES; $sample++) {
        echo $time($times) / $times, "\n";
    }
}

/** @param list<string> $names */
function compete(array $names, int $rounds): array
{
    $best = [];

    for ($round = 0; $round < $rounds; $round++) {
        foreach (array_keys(SCENARIOS) as $scenario) {
            foreach ([...array_slice($names, $round % count($names)), ...array_slice($names, 0, $round % count($names))] as $name) {
                $command = [PHP_BINARY, '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=disable', '-d', 'opcache.file_update_protection=0', __FILE__, '--measure', $name, $scenario];
                $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
                $samples = array_map(floatval(...), array_filter(explode("\n", (string) stream_get_contents($pipes[1]))));

                if (proc_close($process) !== 0) {
                    throw new \RuntimeException("{$name}, {$scenario} failed.");
                }

                if ($samples !== []) {
                    $best[$name][$scenario] = min($best[$name][$scenario] ?? INF, ...$samples);
                }
            }
        }
    }

    return $best;
}

if (($argv[1] ?? '') === '--measure') {
    measure($argv[2], $argv[3]);
    exit;
}

$options = getopt('', ['rounds:', 'only:', 'json:']);
$names = isset($options['only']) ? explode(';', (string) $options['only']) : array_keys(engines());
$best = compete($names, (int) ($options['rounds'] ?? 5));
$format = static fn(?float $ns): string => match (true) {
    $ns === null => '—',
    $ns >= 1000 => number_format($ns / 1000, 1) . ' µs',
    default => number_format($ns, 0) . ' ns',
};

echo 'PHP ', PHP_VERSION, ", OPcache on, JIT off\n\n| Container | ", implode(' | ', array_keys(SCENARIOS)), " |\n|---|---:|---:|---:|---:|\n";

foreach ($names as $name) {
    echo "| {$name} | ", implode(' | ', array_map(static fn(string $s): string => $format($best[$name][$s] ?? null), array_keys(SCENARIOS))), " |\n";
}

if (isset($options['json'])) {
    file_put_contents((string) $options['json'], json_encode(['php' => PHP_VERSION, 'nanoseconds' => $best], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
}
