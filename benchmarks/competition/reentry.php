<?php

declare(strict_types=1);

/**
 * What it costs that a constructor asks the container (ADR-013):
 *
 *   php benchmarks/competition/reentry.php
 *   KDI_PACKAGE=../another-checkout php benchmarks/competition/reentry.php
 *
 * The operation is `application` of run.php: boot a container of 301 services
 * and serve one request. Here the constructors of some that the request builds
 * take the container too, and ask it for one service more or do something else.
 *
 * It prints the instructions of a request, which Valgrind counts and nothing
 * else on the machine changes.
 */

namespace Bench;

use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use Psr\Container\ContainerInterface;

require (getenv('KDI_PACKAGE') ?: dirname(__DIR__, 2)) . '/vendor/autoload.php';
require __DIR__ . '/graph.php';

const SCENARIOS = [
    'no constructor takes the container' => [0, 'ask'],
    '5 take it and ask for a service' => [5, 'ask'],
    '20 take it and ask for a service' => [20, 'ask'],
    '20 take it and ask for nothing' => [20, 'run'],
];

/** @return list<class-string> The first services that the request builds and that are not infrastructure. */
function takers(int $count): array
{
    $built = [];
    $visit = static function (string $class) use (&$visit, &$built): void {
        if (! isset($built[$class])) {
            array_map($visit, graph()[$class]);
            $built[$class] = true;
        }
    };
    array_map($visit, requests()[0]);

    return array_slice(array_values(array_filter(array_keys($built), static fn(string $class): bool => ! str_contains($class, 'Infrastructure'))), 0, $count);
}

/** Loads the classes and the container that is compiled from them, both through OPcache. */
function definitions(int $takers, string $body): CompiledDefinitions
{
    $directory = sys_get_temp_dir() . '/kdi-reentry-' . bin2hex(random_bytes(6));
    mkdir($directory);
    $positions = array_flip(takers($takers));
    $services = [...array_keys(graph()), ...array_map(static fn(int $n): string => "Bench\\Asked{$n}", $positions)];
    $code = "<?php\n\nnamespace Bench;\n" . implode('', array_map(static fn(int $n): string => "\nfinal class Asked{$n} {}\n", $positions));

    foreach (graph() as $class => $dependencies) {
        $parameters = array_map(static fn(string $type, int $n): string => "public \\{$type} \$d{$n}", $dependencies, array_keys($dependencies));
        $does = '{}';

        if (isset($positions[$class])) {
            $parameters[] = '\\' . ContainerInterface::class . ' $container';
            $does = $body === 'ask' ? "{ \$container->get(Asked{$positions[$class]}::class); }" : '{ \\spl_object_id($this); }';
        }

        $code .= sprintf("\nfinal class %s\n{\n    public function __construct(%s) %s\n}\n", substr($class, 6), implode(', ', $parameters), $does);
    }

    file_put_contents("{$directory}/classes.php", $code);
    require "{$directory}/classes.php";
    $source = new Container();
    array_map($source->singleton(...), $services);
    new ContainerCompiler()->compile($source->freeze(), "{$directory}/compiled.php", 'Compiled', 'Bench\\Reentry');
    require "{$directory}/compiled.php";
    array_map(unlink(...), glob("{$directory}/*"));
    rmdir($directory);

    return new Reentry\Compiled();
}

function serve(int $takers, string $body, int $requests): void
{
    gc_disable();
    $definitions = definitions($takers, $body);
    $asked = requests()[0];

    for ($request = 0; $request < $requests; $request++) {
        $container = Container::fromCompiled($definitions);

        foreach ($asked as $class) {
            $container->get($class);
        }
    }
}

/** @return resource The output of a process that serves the requests while Valgrind counts. */
function counting(int $takers, string $body, int $requests)
{
    $command = [
        'valgrind', '--tool=cachegrind', '--cache-sim=no', '--cachegrind-out-file=/dev/null',
        PHP_BINARY, '-d', 'pcov.enabled=0', '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=disable', '-d', 'opcache.file_update_protection=0', '-d', 'opcache.validate_timestamps=0',
        __FILE__, (string) $takers, $body, (string) $requests,
    ];

    return popen(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', 'r') ?: throw new \RuntimeException('Valgrind did not start.');
}

/** @param resource $process */
function counted($process): int
{
    $output = (string) stream_get_contents($process);

    if (pclose($process) !== 0 || preg_match('/I\s+refs:\s+([\d,]+)/', $output, $found) !== 1) {
        throw new \RuntimeException("Valgrind did not count:\n{$output}");
    }

    return (int) str_replace(',', '', $found[1]);
}

graph(application());

if ($argc === 4) {
    serve((int) $argv[1], $argv[2], (int) $argv[3]);

    return;
}

$processes = array_map(static fn(array $scenario): array => [counting(...[...$scenario, 10]), counting(...[...$scenario, 30])], SCENARIOS);

foreach ($processes as $name => [$few, $many]) {
    printf("%-36s %11s\n", $name, number_format((counted($many) - counted($few)) / 20));
}
