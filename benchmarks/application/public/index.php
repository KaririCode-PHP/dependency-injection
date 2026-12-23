<?php

declare(strict_types=1);

/**
 * The front controller of every engine. The header X-Bench says how long the
 * container took: its autoloader and its boot, and everything it was asked for.
 */

use Shop\Http\Kernel;
use Shop\Http\Locator;
use Shop\Http\Request;

$started = hrtime(true);
$directory = dirname(__DIR__) . '/engines/' . getenv('BENCH_ENGINE');
require $directory . '/vendor/autoload.php';
$container = (require $directory . '/engine.php')->boot($directory . '/build');
$booted = hrtime(true);
$kernel = $container->get(Kernel::class);
$resolved = hrtime(true);
$response = $kernel->handle(Request::fromGlobals());
$later = $container->get(Locator::class)->nanoseconds;
$response->with('X-Bench', implode(' ', [$booted - $started, $resolved - $booted + $later, memory_get_peak_usage()]))->send();
