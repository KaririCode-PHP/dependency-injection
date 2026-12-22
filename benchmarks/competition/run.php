<?php

declare(strict_types=1);

/**
 * Container competition: one process per engine, scenario and round.
 *
 *   composer install --working-dir=benchmarks/competition
 *   php benchmarks/competition/run.php [--rounds=5] [--only="Name;Name"] [--scenarios="name;name"] [--json=FILE]
 *
 * KDI_PACKAGE=DIR measures another checkout of this package, such as the last
 * release. PHP_CGI names the php-cgi of the "first" scenario, which is left
 * out when there is none.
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
    'application' => 'boot the container of the application and serve one of its requests',
    'first' => 'the request of the 60 services when the classes have to be loaded, as under PHP-FPM',
    'shared' => 'ask for a shared service that already exists',
    'fresh' => 'build one object with three shared dependencies',
    'chain' => 'build a chain of ten objects, none shared',
];
const SAMPLES = 7;
const SAMPLE_NS = 40_000_000;
const OPCACHE = ['-d', 'opcache.jit=disable', '-d', 'opcache.file_update_protection=0', '-d', 'opcache.validate_timestamps=0'];

/** One sample per line, in nanoseconds per operation; nothing when the package lacks the lifetime. */
function measure(string $name, string $scenario): void
{
    if ($scenario === 'application') {
        graph(application());
    }

    $directory = workspace();
    writeClasses($directory . '/classes.php');
    require $directory . '/classes.php';
    $engine = engines()[$name]['engine'];
    $engine->prepare($directory);
    $engine->load($directory);
    $root = 'Bench\\Service' . (SERVICES - 1);
    $container = $engine->boot();

    if ($scenario !== 'application') {
        $engine->get($container, $root);
    }

    if ($scenario === 'chain' && $engine->fresh($container, 'Bench\\Link9') === null) {
        return;
    }

    $requests = requests();
    $served = 0;
    $operation = match ($scenario) {
        'request' => static fn(): object => $engine->get($engine->boot(), $root),
        'application' => static function () use ($engine, $requests, &$served): void {
            $container = $engine->boot();

            foreach ($requests[$served++ % count($requests)] as $class) {
                $engine->get($container, $class);
            }
        },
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
    $time(60);
    $times = max(12, (int) (SAMPLE_NS / max(1, $time(240) / 240)));
    $times -= $times % count($requests);

    for ($sample = 0; $sample < SAMPLES; $sample++) {
        echo $time($times) / $times, "\n";
    }
}

/**
 * php-cgi serves one script again and again, each time as a new request:
 * classes are found and declared again, from OPcache, as under PHP-FPM. What a
 * request that asks for nothing takes is subtracted.
 */
function measureFirst(string $name): void
{
    $php = getenv('PHP_CGI') ?: trim((string) shell_exec('command -v php-cgi' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . ' || command -v php-cgi'));

    if ($php === '') {
        return;
    }

    $directory = workspace();
    engines()[$name]['engine']->prepare(prepared($directory));

    for ($sample = 0; $sample < SAMPLES; $sample++) {
        $environment = ['KDI_DIRECTORY' => $directory, 'KDI_ENGINE' => $name];

        echo served($php, $environment) - served($php, $environment + ['KDI_IDLE' => '1']), "\n";
    }
}

/** Writes each class to a file of its own, and the graph for the packages that register it on every boot. */
function prepared(string $directory): string
{
    foreach (classFiles() as $class => $code) {
        file_put_contents("{$directory}/{$class}.php", "<?php\n\nnamespace Bench;\n{$code}");
    }

    file_put_contents($directory . '/graph.php', '<?php return ' . var_export(graph(), true) . ';');
    spl_autoload_register(static fn(string $class) => is_file($file = $directory . '/' . substr($class, 6) . '.php') && require $file);

    return $directory;
}

/** @param array<string, string> $environment */
function served(string $php, array $environment): float
{
    $command = [$php, '-d', 'opcache.enable=1', ...OPCACHE, '-T', '100,400', __DIR__ . '/request.php'];
    $process = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment + getenv());
    $report = (string) stream_get_contents($pipes[2]);

    if (proc_close($process) !== 0 || preg_match('/Elapsed time: ([\d.]+) sec/', $report, $match) !== 1) {
        throw new \RuntimeException("{$environment['KDI_ENGINE']} did not serve its requests: {$report}");
    }

    return (float) $match[1] / 400 * 1e9;
}

function workspace(): string
{
    $directory = sys_get_temp_dir() . '/kdi-competition-' . getmypid();
    mkdir($directory);

    return $directory;
}

/** @param list<string> $names @param list<string> $scenarios */
function compete(array $names, array $scenarios, int $rounds): array
{
    $best = [];

    for ($round = 0; $round < $rounds; $round++) {
        foreach ($scenarios as $scenario) {
            foreach ([...array_slice($names, $round % count($names)), ...array_slice($names, 0, $round % count($names))] as $name) {
                $command = [PHP_BINARY, '-d', 'opcache.enable_cli=1', ...OPCACHE, __FILE__, '--measure', $name, $scenario];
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
    $argv[3] === 'first' ? measureFirst($argv[2]) : measure($argv[2], $argv[3]);
    exit;
}

$options = getopt('', ['rounds:', 'only:', 'scenarios:', 'json:']);
$names = isset($options['only']) ? explode(';', (string) $options['only']) : array_keys(engines());
$scenarios = isset($options['scenarios']) ? explode(';', (string) $options['scenarios']) : array_keys(SCENARIOS);
$best = compete($names, $scenarios, (int) ($options['rounds'] ?? 5));
$format = static fn(?float $ns): string => match (true) {
    $ns === null => '—',
    $ns >= 1000 => number_format($ns / 1000, 1) . ' µs',
    default => number_format($ns, 0) . ' ns',
};

echo 'PHP ', PHP_VERSION, ", OPcache on, JIT off\n\n| Container | ", implode(' | ', $scenarios), " |\n|---|", str_repeat('---:|', count($scenarios)), "\n";

foreach ($names as $name) {
    echo "| {$name} | ", implode(' | ', array_map(static fn(string $s): string => $format($best[$name][$s] ?? null), $scenarios)), " |\n";
}

if (isset($options['json'])) {
    file_put_contents((string) $options['json'], json_encode(['php' => PHP_VERSION, 'nanoseconds' => $best], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
}
