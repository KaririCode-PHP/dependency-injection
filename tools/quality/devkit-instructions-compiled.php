<?php

declare(strict_types=1);

/*
 * The compiled container under kcode perf:cachegrind (Specification 4.8.1
 * §13.4): one pass is ten requests, and a request boots the container and
 * builds the 60 shared services of benchmarks/competition. Devkit passes the
 * number of passes in $argv[1]. The path of the generated files is fixed, so
 * that every run hashes the same names, and a request that does not build the
 * last service fails the run (E-094, ADR-013).
 */

namespace Bench;

use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/benchmarks/competition/graph.php';

gc_disable();
// A change of any generated line made the JIT choose other traces and moved
// its count by 58%, so this lane counts the interpreter in both modes.
ini_set('opcache.jit', 'off');

const LANE_REQUESTS = 10;

$directory = sys_get_temp_dir() . '/kariricode-dependency-injection-lane';
is_dir($directory) || mkdir($directory, 0o700, true);
writeClasses($directory . '/classes.php');
touch($directory . '/classes.php', time() - 60); // OPcache does not keep a file written in the last seconds
require $directory . '/classes.php';

$container = new Container();

foreach (array_keys(graph()) as $class) {
    isShared($class) ? $container->singleton($class) : $container->bind($class);
}

new ContainerCompiler()->compile(source: $container->freeze(), outputPath: $directory . '/compiled.php', className: 'Compiled', namespace: 'Bench\\Lane');
touch($directory . '/compiled.php', time() - 60);
require $directory . '/compiled.php';

$last = 'Bench\\Service' . (SERVICES - 1);
$requests = (int) ($argv[1] ?? 1) * LANE_REQUESTS;
$built = 0;

for ($request = 0; $request < $requests; ++$request) {
    $built += (int) (Container::fromCompiled(new Lane\Compiled())->get($last) instanceof $last);
}

array_map(unlink(...), [$directory . '/classes.php', $directory . '/compiled.php']);
rmdir($directory);

if ($built !== $requests) {
    fwrite(STDERR, "The lane served {$built} of {$requests} requests.\n");
    exit(1);
}
