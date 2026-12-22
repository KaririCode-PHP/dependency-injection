<?php

declare(strict_types=1);

/** php prepare.php ENGINE: what a deployment runs, on the PHP that will serve the requests. */

$directory = dirname(__DIR__) . '/engines/' . $argv[1];
require $directory . '/vendor/autoload.php';
is_dir($directory . '/build') || mkdir($directory . '/build');
array_map(unlink(...), glob($directory . '/build/*'));
(require $directory . '/engine.php')->prepare(require dirname(__DIR__) . '/build/services.php', $directory . '/build');
