<?php

declare(strict_types=1);

/**
 * One request to the 60 services, served by the php-cgi that run.php starts.
 * It has one autoloader for the packages, that of the engine, and one for the
 * classes of the graph. With KDI_IDLE it only loads what every request loads.
 */

namespace Bench;

$directory = (string) getenv('KDI_DIRECTORY');
$name = (string) getenv('KDI_ENGINE');

require str_starts_with($name, 'KaririCode')
    ? (getenv('KDI_PACKAGE') ?: dirname(__DIR__, 2)) . '/vendor/autoload.php'
    : __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/graph.php';
require __DIR__ . '/engines.php';

spl_autoload_register(static function (string $class) use ($directory): void {
    if (str_starts_with($class, 'Bench\\')) {
        require $directory . '/' . substr($class, 6) . '.php';
    }
}, prepend: true);
graph(require $directory . '/graph.php');
$engine = engines()[$name]['engine'];

if (getenv('KDI_IDLE') === false) {
    $engine->load($directory);
    $engine->get($engine->boot(), 'Bench\\Service59');
}
