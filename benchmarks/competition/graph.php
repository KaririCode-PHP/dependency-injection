<?php

declare(strict_types=1);

/**
 * The object graph every container builds: 60 shared services in layers, each
 * with up to three constructor dependencies, all reachable from the last one;
 * one class built on every request for it, with three shared dependencies;
 * and a chain of ten such classes, each holding the one before it.
 */

namespace Bench;

const SERVICES = 60;
const CHAIN = 10;

/** @return array<class-string, list<class-string>> Class name => constructor dependencies, dependencies first. */
function graph(): array
{
    static $graph = [];

    if ($graph !== []) {
        return $graph;
    }

    for ($i = 0; $i < SERVICES; $i++) {
        $graph["Bench\\Service{$i}"] = array_values(array_unique(array_map(
            static fn(int $dependency): string => "Bench\\Service{$dependency}",
            array_filter([$i - 1, intdiv($i, 2) - 1, intdiv($i, 3) - 1], static fn(int $d): bool => $d >= 0),
        )));
    }

    $graph['Bench\\Fresh'] = ['Bench\\Service10', 'Bench\\Service20', 'Bench\\Service30'];

    for ($i = 0; $i < CHAIN; $i++) {
        $graph["Bench\\Link{$i}"] = $i === 0 ? [] : ['Bench\\Link' . ($i - 1)];
    }

    return $graph;
}

function isShared(string $class): bool
{
    return str_starts_with($class, 'Bench\\Service');
}

/** Writes the classes to one file, so that OPcache compiles them as it would an application's. */
function writeClasses(string $path): void
{
    $code = "<?php\n\nnamespace Bench;\n";

    foreach (graph() as $class => $dependencies) {
        $parameters = array_map(static fn(string $type, int $n): string => "public \\{$type} \$d{$n}", $dependencies, array_keys($dependencies));
        $code .= sprintf("\nfinal class %s\n{\n    public function __construct(%s) {}\n}\n", substr($class, 6), implode(', ', $parameters));
    }

    file_put_contents($path, $code);
}
