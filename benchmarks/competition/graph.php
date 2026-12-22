<?php

declare(strict_types=1);

/**
 * The object graphs that every container builds, each a list of classes with
 * their constructor dependencies, dependencies first.
 *
 * The 60 services are shared, in layers, each with up to three dependencies,
 * and all reachable from the last one. With them come one class built on every
 * request for it, with three shared dependencies, and a chain of ten such
 * classes, each holding the one before it.
 *
 * The application has 301 shared services: 30 of infrastructure that the rest
 * share, 60 repositories, 100 domain services and 111 that a request asks for
 * by name, controllers and the like. A request asks for 11, which take about 80
 * others with them.
 */

namespace Bench;

use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

const SERVICES = 60;
const CHAIN = 10;

/**
 * The graph this process measures: the 60 services, unless another was chosen.
 *
 * @param array<class-string, list<class-string>>|null $choose
 *
 * @return array<class-string, list<class-string>> Class name => constructor dependencies.
 */
function graph(?array $choose = null): array
{
    static $graph = null;

    return $graph = $choose ?? $graph ?? services();
}

/** @return array<class-string, list<class-string>> */
function services(): array
{
    $graph = [];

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

/** @return array<class-string, list<class-string>> */
function application(): array
{
    $random = new Randomizer(new Xoshiro256StarStar(7));
    $some = static function (int $least, int $most, string $kind, int $of) use ($random): array {
        $count = min($of, $random->getInt($least, $most));

        return array_map(static fn(int $n): string => "Bench\\{$kind}{$n}", $count === 0 ? [] : $random->shuffleArray($random->pickArrayKeys(range(0, $of - 1), $count)));
    };
    $graph = [];

    for ($i = 0; $i < 30; $i++) {
        $graph["Bench\\Infrastructure{$i}"] = $i === 0 ? [] : $some(0, 3, 'Infrastructure', $i);
    }

    for ($i = 0; $i < 60; $i++) {
        $graph["Bench\\Repository{$i}"] = $some(1, 3, 'Infrastructure', 30);
    }

    for ($i = 0; $i < 100; $i++) {
        $graph["Bench\\Domain{$i}"] = [...$some(1, 2, 'Repository', 60), ...$some(0, 1, 'Infrastructure', 30), ...($i === 0 ? [] : $some(0, 2, 'Domain', $i))];
    }

    for ($i = 0; $i < 60; $i++) {
        $graph["Bench\\Controller{$i}"] = [...$some(1, 4, 'Domain', 100), ...$some(0, 2, 'Infrastructure', 30)];
    }

    for ($i = 0; $i < 30; $i++) {
        $graph["Bench\\Listener{$i}"] = [...$some(0, 2, 'Domain', 100), ...$some(1, 2, 'Infrastructure', 30)];
    }

    for ($i = 0; $i < 20; $i++) {
        $graph["Bench\\Middleware{$i}"] = $some(1, 3, 'Infrastructure', 30);
    }

    $graph['Bench\\Kernel'] = $some(10, 10, 'Infrastructure', 30);

    return $graph;
}

/** @return list<list<class-string>> What each of twelve requests to the application asks for. */
function requests(): array
{
    $random = new Randomizer(new Xoshiro256StarStar(11));
    $requests = [];

    for ($i = 0; $i < 12; $i++) {
        $requests[] = [
            'Bench\\Kernel',
            ...array_map(static fn(int $n): string => "Bench\\Middleware{$n}", range(0, 5)),
            'Bench\\Controller' . $random->getInt(0, 59),
            ...array_map(static fn(int $n): string => "Bench\\Listener{$n}", $random->pickArrayKeys(range(0, 29), 3)),
        ];
    }

    return $requests;
}

function isShared(string $class): bool
{
    return $class !== 'Bench\\Fresh' && ! str_starts_with($class, 'Bench\\Link');
}

/** Whether something asks the container for the class, and not only another class. */
function isAskedFor(string $class): bool
{
    return \in_array($class, ['Bench\\Service' . (SERVICES - 1), 'Bench\\Fresh', 'Bench\\Link' . (CHAIN - 1)], true)
        || preg_match('/^Bench\\\\(Controller|Listener|Middleware|Kernel)/', $class) === 1;
}

/** @return array<string, string> Class name without its namespace => the code of its file. */
function classFiles(): array
{
    $files = [];

    foreach (graph() as $class => $dependencies) {
        $parameters = array_map(static fn(string $type, int $n): string => "public \\{$type} \$d{$n}", $dependencies, array_keys($dependencies));
        $files[substr($class, 6)] = sprintf("\nfinal class %s\n{\n    public function __construct(%s) {}\n}\n", substr($class, 6), implode(', ', $parameters));
    }

    return $files;
}

/** Writes the classes to one file, so that OPcache compiles them as it would an application's. */
function writeClasses(string $path): void
{
    file_put_contents($path, "<?php\n\nnamespace Bench;\n" . implode('', classFiles()));
}
