<?php

declare(strict_types=1);

/**
 * php report.php DIR: the tables of DIR/raw.jsonl and DIR/instructions.jsonl,
 * either of them compressed or not.
 *
 * A value is the geometric mean of the rounds, so what two containers differ by
 * is the mean of their ratios inside each round, which the speed of the machine
 * at that moment does not change. The kind of processor does change it: the last
 * tables tell them apart, and the interval counts each machine once.
 */

const BASE = 'kariricode';

/** Student's t for 95% confidence, with 1 degree of freedom, 2 and so on. */
const STUDENT = [12.706, 4.303, 3.182, 2.776, 2.571, 2.447, 2.365, 2.306, 2.262, 2.228, 2.201, 2.179, 2.160, 2.145, 2.131, 2.120, 2.110, 2.101, 2.093, 2.086, 2.080, 2.074, 2.069];

/** @return list<array<string, mixed>> */
$lines = static function (string $file): array {
    $path = array_find([$file, "{$file}.gz"], static fn(string $path): bool => file_exists($path));

    return $path === null ? [] : array_map(static fn(string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), file("compress.zlib://{$path}", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
};
$ordered = static function (array $values): array {
    sort($values);

    return $values;
};
$median = static function (array $values) use ($ordered): float {
    $values = $ordered($values);
    $middle = intdiv(count($values), 2);

    return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
};
$percentile = static fn(array $values, float $share): float => $ordered($values)[(int) ceil($share * count($values)) - 1];

/** Each request was served in several passes: its median, and the mean of the requests. */
$typical = static function (array $values, int $requests) use ($median): float {
    $passes = array_chunk($values, $requests);

    return array_sum(array_map(static fn(int $i): float => $median(array_column($passes, $i)), range(0, $requests - 1))) / $requests;
};

$mean = static fn(array $values): float => exp(array_sum(array_map(log(...), $values)) / count($values));

/**
 * The rounds of one machine are alike, so what tells how sure the mean is are the machines, or the rounds where there
 * is only one.
 *
 * @param array<string, float> $ratios Machine and round => ratio.
 *
 * @return array{float, float}
 */
$interval = static function (array $ratios) use ($mean): array {
    $samples = [];

    foreach ($ratios as $round => $ratio) {
        $samples[strstr($round, '/', true)][] = $ratio;
    }

    $means = array_map(static fn(array $of): float => log($mean($of)), count($samples) === 1 ? array_chunk(reset($samples), 1) : array_values($samples));
    $count = count($means);

    if ($count === 1) {
        return [NAN, NAN];
    }

    $center = array_sum($means) / $count;
    $variance = array_sum(array_map(static fn(float $value): float => ($value - $center) ** 2, $means)) / ($count - 1);
    $margin = STUDENT[min($count - 1, count(STUDENT)) - 1] * sqrt($variance / $count);

    return [exp($center - $margin), exp($center + $margin)];
};

$cells = $machines = [];

foreach ($lines("{$argv[1]}/raw.jsonl") as $line) {
    $requests = count($line['peak']);
    $boot = $typical($line['boot'], $requests);
    $resolution = $typical($line['resolution'], $requests);
    $machines[$line['machine']] = $line['cpu'];
    $cells[$line['php']][$line['engine']]["{$line['machine']}/{$line['round']}"] = [
        'boot' => $boot,
        'resolution' => $resolution,
        'both' => $boot + $resolution,
        'p50' => $percentile($line['latency'], 0.50),
        'p95' => $percentile($line['latency'], 0.95),
        'p99' => $percentile($line['latency'], 0.99),
        'per_second' => $line['load']['per_second'],
        'load_p50' => $line['load']['p50'],
        'load_p95' => $line['load']['p95'],
        'load_p99' => $line['load']['p99'],
        'first' => $line['first'][0],
        'peak' => array_sum($line['peak']) / $requests / 1024,
        'opcache' => $line['opcache']['container'] / 1024,
        'client_busy' => $line['load']['client_busy'],
    ];
}

$instructions = [];

foreach ($lines("{$argv[1]}/instructions.jsonl") as $line) {
    $instructions[$line['php']][$line['engine']] = $line['instructions'];
}

$row = static function (array $columns): void {
    echo '| ', implode(' | ', $columns), " |\n";
};
$difference = static function (array $cell, array $base, string $what) use ($mean, $interval): string {
    $ratios = [];

    foreach ($cell as $round => $measured) {
        $ratios[$round] = $measured[$what] / $base[$round][$what];
    }

    [$low, $high] = $interval($ratios);

    return sprintf('%+.1f%% (%+.1f to %+.1f)', 100 * ($mean($ratios) - 1), 100 * ($low - 1), 100 * ($high - 1));
};
$cells === [] || printf("%d rounds on %d machine(s): %s\n", count(reset($cells)[BASE]), count($machines), implode(', ', array_unique($machines)));

foreach ($cells as $php => $engines) {
    ksort($engines);
    echo "\n## PHP {$php}\n\n";
    $row(['Container', 'Boot µs', 'Resolution µs', 'P50 µs', 'P95 µs', 'P99 µs', 'Requests/s', 'P50 loaded µs', 'P95 loaded µs', 'P99 loaded µs', 'First request ms', 'Peak memory KB', 'OPcache KB']);
    $row(['---', ...array_fill(0, 12, '---:')]);

    foreach ($engines as $engine => $rounds) {
        $value = static fn(string $what, int $decimals = 0): string => number_format($mean(array_column($rounds, $what)), $decimals);
        $row([$engine, $value('boot', 1), $value('resolution', 1), $value('p50'), $value('p95'), $value('p99'), $value('per_second'), $value('load_p50'), $value('load_p95'), $value('load_p99'), number_format($mean(array_column($rounds, 'first')) / 1000, 1), $value('peak'), $value('opcache')]);
    }

    echo "\nAgainst ", BASE, " in the same round:\n\n";
    $row(['Container', 'Boot and resolution', 'P50', 'P95', 'P99', 'Requests/s']);
    $row(['---', ...array_fill(0, 5, '---:')]);

    foreach ($engines as $engine => $rounds) {
        $engine === BASE || $row([$engine, ...array_map(static fn(string $what): string => $difference($rounds, $engines[BASE], $what), ['both', 'p50', 'p95', 'p99', 'per_second'])]);
    }
}

if (count($cells) === 2) {
    [$old, $new] = array_keys($cells);
    echo "\n## PHP {$new} against {$old}\n\n";
    $row(['Container', 'Boot and resolution', 'P50', 'P95', 'P99', 'Requests/s']);
    $row(['---', ...array_fill(0, 5, '---:')]);

    foreach ($cells[$new] as $engine => $rounds) {
        $row([$engine, ...array_map(static fn(string $what): string => $difference($rounds, $cells[$old][$engine], $what), ['both', 'p50', 'p95', 'p99', 'per_second'])]);
    }
}

$processors = array_unique($machines);
sort($processors);

foreach (count($processors) < 2 ? [] : ['both' => 'Boot and resolution', 'per_second' => 'Requests/s'] as $what => $title) {
    $engines = array_diff(array_keys(reset($cells)), [BASE]);
    sort($engines);
    echo "\n## {$title} against ", BASE, " on each processor, both versions of PHP\n\n";
    $row(['Processor', 'Rounds', ...$engines]);
    $row(['---', ...array_fill(0, 1 + count($engines), '---:')]);

    foreach ($processors as $processor) {
        $ratios = [];

        foreach ($cells as $measured) {
            foreach ($measured[BASE] as $round => $base) {
                foreach ($machines[strstr($round, '/', true)] === $processor ? $engines : [] as $engine) {
                    $ratios[$engine][] = $measured[$engine][$round][$what] / $base[$what];
                }
            }
        }

        $row([$processor, (string) count(reset($ratios)), ...array_map(static fn(string $engine): string => sprintf('%+.1f%%', 100 * ($mean($ratios[$engine]) - 1)), $engines)]);
    }
}

if ($instructions !== []) {
    echo "\n## Instructions of one request\n\n";
    $row(['Container', ...array_merge(...array_map(static fn(string $php): array => ["PHP {$php}", 'of the container'], array_keys($instructions)))]);
    $row(['---', ...array_fill(0, 2 * count($instructions), '---:')]);

    foreach (array_keys(reset($instructions)) as $engine) {
        $row([$engine, ...array_merge(...array_map(static fn(array $counted): array => [number_format($counted[$engine]), number_format($counted[$engine] - $counted['by-hand'])], array_values($instructions)))]);
    }
}

$cells === [] || printf("\nThe client used at most %d%% of one processor under load.\n", 100 * max(array_map(static fn(array $engines): float => max(array_map(static fn(array $rounds): float => max(array_column($rounds, 'client_busy')), $engines)), $cells)));
