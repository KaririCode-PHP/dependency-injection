<?php

declare(strict_types=1);

/**
 * What the boot of a compiled container costs as the application grows (ADR-015):
 *
 *   php benchmarks/competition/boot.php
 *   KDI_PACKAGE=../another-checkout php benchmarks/competition/boot.php
 *
 * A request boots the container, registers what cannot be compiled and asks
 * for nothing. php-cgi serves it again and again, each time as a new request
 * with OPcache warm, as under PHP-FPM. PHP_CGI names it.
 *
 * It prints the instructions of a request, which Valgrind counts.
 */

namespace Bench;

use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;

require (getenv('KDI_PACKAGE') ?: dirname(__DIR__, 2)) . '/vendor/autoload.php';
require __DIR__ . '/valgrind.php';

/** Services, factories registered in each request, decorators and contextual bindings. */
const SCENARIOS = [
    '300 services' => [300, 0, 0, 0],
    '3,000 services' => [3_000, 0, 0, 0],
    '300 services, a factory' => [300, 1, 0, 0],
    '3,000 services, a factory' => [3_000, 1, 0, 0],
    '300 services, a decorator' => [300, 0, 1, 0],
    '300 services, 50 decorators' => [300, 0, 50, 0],
    '300 services, 50 contextual bindings' => [300, 0, 0, 50],
];

$directory = getenv('KDI_DIRECTORY');
spl_autoload_register(static function (string $class) use (&$directory): void {
    if (str_starts_with($class, 'Bench\\Of\\')) {
        require $directory . '/' . substr($class, 9) . '.php';
    }
}, prepend: true);

if ($directory !== false) {
    $class = (string) getenv('KDI_CLASS');
    require "{$directory}/{$class}.php";
    $container = Container::fromCompiled(new ("Bench\\{$class}")());

    for ($factory = 0; $factory < (int) getenv('KDI_FACTORIES'); $factory++) {
        $container->singleton("given{$factory}", static fn(): \stdClass => new \stdClass());
    }

    return;
}

$cgi = getenv('PHP_CGI') ?: trim((string) shell_exec('command -v php-cgi' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . ' || command -v php-cgi')) ?: throw new \RuntimeException('PHP_CGI has to name php-cgi.');
$directory = sys_get_temp_dir() . '/kdi-boot-' . bin2hex(random_bytes(6));
mkdir($directory);

// Each service implements an interface of its own, which a decorator implements too and a user needs.
foreach (range(0, max(array_column(SCENARIOS, 0)) - 1) as $n) {
    $classes = ["Contract{$n}" => "interface Contract{$n} {}", "Service{$n}" => "final class Service{$n} implements Contract{$n} {}"];

    if ($n < max([...array_column(SCENARIOS, 2), ...array_column(SCENARIOS, 3)])) {
        $classes["Decorator{$n}"] = "final class Decorator{$n} implements Contract{$n} { public function __construct(public readonly Contract{$n} \$inner) {} }";
        $classes["User{$n}"] = "final class User{$n} { public function __construct(public readonly Contract{$n} \$service) {} }";
    }

    foreach ($classes as $class => $code) {
        file_put_contents("{$directory}/{$class}.php", "<?php\n\nnamespace Bench\\Of;\n\n{$code}\n");
    }
}

$processes = [];

foreach (array_values(SCENARIOS) as $i => [$services, $factories, $decorators, $contextual]) {
    $container = new Container();

    for ($n = 0; $n < $services; $n++) {
        $container->singleton("Bench\\Of\\Contract{$n}", "Bench\\Of\\Service{$n}");
        $n < $factories && $container->singleton("given{$n}", static fn(): \stdClass => new \stdClass());
        $n < $decorators && $container->decorate("Bench\\Of\\Contract{$n}", "Bench\\Of\\Decorator{$n}");

        if ($n < $contextual) {
            $container->singleton("Bench\\Of\\User{$n}");
            $container->when("Bench\\Of\\User{$n}")->needs("Bench\\Of\\Contract{$n}")->give("Bench\\Of\\Service{$n}");
        }
    }

    new ContainerCompiler()->compile($container->freeze(), "{$directory}/Compiled{$i}.php", "Compiled{$i}", 'Bench');
    $served = static fn(int $requests) => counting([$cgi, '-q', '-T', (string) $requests, __FILE__], ['KDI_DIRECTORY' => $directory, 'KDI_CLASS' => "Compiled{$i}", 'KDI_FACTORIES' => (string) $factories]);
    $processes[] = [$served(10), $served(30)];
}

foreach (array_keys(SCENARIOS) as $i => $name) {
    printf("%-38s %11s\n", $name, number_format((counted($processes[$i][1]) - counted($processes[$i][0])) / 20));
}

array_map(unlink(...), glob("{$directory}/*"));
rmdir($directory);
