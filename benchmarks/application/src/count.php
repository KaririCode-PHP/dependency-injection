<?php

declare(strict_types=1);

/**
 * php count.php: the instructions that PHP-FPM executes for one request, by
 * engine, counted by Valgrind. One worker serves the requests once and, in
 * another run, twice: the difference is the second time, with OPcache warm.
 */

use Bench\FastCgi;
use Bench\Pool;

require __DIR__ . '/FastCgi.php';
require __DIR__ . '/Pool.php';

$root = dirname(__DIR__);
$requests = array_map(static fn(array $request): string => FastCgi::encode($request, "{$root}/public/index.php"), require __DIR__ . '/requests.php');

if (isset($argv[2])) {
    [, $engine, $times] = $argv;
    $log = sys_get_temp_dir() . '/count-' . getmypid();
    $pool = new Pool($root, $engine, 1, ['valgrind', '--tool=cachegrind', '--cache-sim=no', '--cachegrind-out-file=/dev/null', "--log-file={$log}.%p"], $times * count($requests));
    $worker = $pool->workers()[0];

    foreach (array_merge(...array_fill(0, (int) $times, $requests)) as $request) {
        str_contains($pool->client->send($request)[1], 'X-Bench: ') || throw new RuntimeException("{$engine} failed.");
    }

    // The worker ends after its last request, and Valgrind writes what it counted.
    $pool->wait(static fn(): bool => preg_match('/I\s+refs:\s+[\d,]+/', (string) file_get_contents("{$log}.{$worker}")) === 1);
    preg_match('/I\s+refs:\s+([\d,]+)/', (string) file_get_contents("{$log}.{$worker}"), $found);
    echo strtr($found[1], [',' => '']);
    $pool->stop();
    exit;
}

$waiting = [];

foreach (glob("{$root}/engines/*", GLOB_ONLYDIR) as $directory) {
    array_push($waiting, [basename($directory), 1], [basename($directory), 2]);
}

$running = $counted = [];

while ($waiting !== [] || $running !== []) {
    while ($waiting !== [] && count($running) < (int) (getenv('COUNTERS') ?: 3)) {
        [$engine, $times] = array_shift($waiting);
        $process = proc_open([PHP_BINARY, __FILE__, $engine, (string) $times], [1 => ['pipe', 'w']], $pipes);
        $running[] = [$engine, $times, $process, $pipes[1]];
    }

    usleep(50_000);

    foreach ($running as $i => [$engine, $times, $process, $pipe]) {
        if (proc_get_status($process)['running']) {
            continue;
        }

        $counted[$engine][$times] = (int) stream_get_contents($pipe);
        unset($running[$i]);
    }
}

foreach ($counted as $engine => [1 => $once, 2 => $twice]) {
    $once > 0 && $twice > $once || throw new RuntimeException("{$engine} was not counted.");
    echo json_encode(['php' => PHP_VERSION, 'engine' => $engine, 'instructions' => intdiv($twice - $once, count($requests))], JSON_THROW_ON_ERROR), "\n";
}
