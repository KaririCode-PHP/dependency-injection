<?php

declare(strict_types=1);

/**
 * php measure.php ROUND: measures every engine once and prints a line of JSON
 * for each. The order of the engines rotates with the round.
 *
 * WORKER_CPUS and CLIENT_CPUS, in the form of taskset, keep PHP-FPM and this
 * client on processors of their own.
 */

use Bench\FastCgi;
use Bench\Pool;

require __DIR__ . '/FastCgi.php';
require __DIR__ . '/Pool.php';

const WORKERS = 2;
const CONNECTIONS = 2 * WORKERS;

$root = dirname(__DIR__);
$round = (int) $argv[1];
$requests = require __DIR__ . '/requests.php';
$encoded = array_map(static fn(array $request): string => FastCgi::encode($request, "{$root}/public/index.php"), $requests);
$status = FastCgi::encode(['GET', '/status', '', '', ''], "{$root}/public/status.php");
$engines = array_map(basename(...), glob("{$root}/engines/*", GLOB_ONLYDIR));
$engines = [...array_slice($engines, $round % count($engines)), ...array_slice($engines, 0, $round % count($engines))];
$cpu = preg_match('/^model name\s*: (.+)$/m', (string) file_get_contents('/proc/cpuinfo'), $found) === 1 ? $found[1] : php_uname('m');
$pin = static fn(string $cpus): array => $cpus === '' ? [] : ['taskset', '--cpu-list', $cpus];
$client = (string) getenv('CLIENT_CPUS');
$client === '' || exec("taskset --cpu-list --pid {$client} " . getmypid());

/** @return array{float, float, float, int} The microseconds of the whole, of the boot and of the resolution, and the peak memory. */
$read = static function (array $answer): array {
    [$nanoseconds, $output] = $answer;

    if (preg_match('/^X-Bench: (\d+) (\d+) (\d+)\r?$/m', $output, $found) !== 1 || preg_match('/^Status: (?!201)/m', $output) === 1) {
        throw new RuntimeException("Not the expected answer:\n{$output}");
    }

    return [round($nanoseconds / 1000, 1), round((int) $found[1] / 1000, 1), round((int) $found[2] / 1000, 1), (int) $found[3]];
};
$percentile = static function (array $values, float $share): float {
    sort($values);

    return $values[(int) ceil($share * count($values)) - 1];
};

foreach ($engines as $engine) {
    $pool = new Pool($root, $engine, WORKERS, $pin((string) getenv('WORKER_CPUS')));
    $first = $read($pool->client->send($encoded[0]));

    // Both workers, and the statistics of the queries, get to know every request.
    $pool->client->sendTogether([...$encoded, ...$encoded], CONNECTIONS);

    $alone = [];

    for ($pass = 0; $pass < 5; $pass++) {
        foreach ($encoded as $request) {
            $alone[] = $read($pool->client->send($request));
        }
    }

    $load = array_merge(...array_fill(0, 10, $encoded));
    $usage = getrusage();
    $start = hrtime(true);
    $answers = $pool->client->sendTogether($load, CONNECTIONS);
    $seconds = (hrtime(true) - $start) / 1e9;
    $used = getrusage();
    $busy = array_sum(array_map(static fn(string $kind): float => $used["ru_{$kind}.tv_sec"] - $usage["ru_{$kind}.tv_sec"] + ($used["ru_{$kind}.tv_usec"] - $usage["ru_{$kind}.tv_usec"]) / 1e6, ['utime', 'stime']));
    $together = array_column(array_map($read, $answers), 0);

    echo json_encode([
        'machine' => getenv('BENCH_MACHINE') ?: 'local',
        'cpu' => $cpu,
        'php' => PHP_VERSION,
        'round' => $round,
        'engine' => $engine,
        'first' => array_slice($first, 0, 3),
        'latency' => array_column($alone, 0),
        'boot' => array_column($alone, 1),
        'resolution' => array_column($alone, 2),
        'peak' => array_column(array_slice($alone, 0, count($encoded)), 3),
        'load' => [
            'per_second' => round(count($load) / $seconds, 1),
            'p50' => $percentile($together, 0.5),
            'p95' => $percentile($together, 0.95),
            'p99' => $percentile($together, 0.99),
            'client_busy' => round($busy / $seconds, 2),
        ],
        'opcache' => json_decode(substr(strstr($pool->client->send($status)[1], "\r\n\r\n"), 4), true, 512, JSON_THROW_ON_ERROR),
    ], JSON_THROW_ON_ERROR), "\n";
    $pool->stop();
}
