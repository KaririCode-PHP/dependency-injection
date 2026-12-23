<?php

declare(strict_types=1);

/** Counts the instructions that a command of PHP executes, which nothing else on the machine changes. */

namespace Bench;

/**
 * @param list<string>          $command
 * @param array<string, string> $environment
 *
 * @return resource The output of the command, which runs while others are started.
 */
function counting(array $command, array $environment = [])
{
    $counter = ['valgrind', '--tool=cachegrind', '--cache-sim=no', '--cachegrind-out-file=/dev/null'];
    $settings = ['pcov.enabled=0', 'opcache.enable=1', 'opcache.enable_cli=1', 'opcache.jit=disable', 'opcache.file_update_protection=0', 'opcache.validate_timestamps=0'];
    $variables = array_map(static fn(string $name, string $value): string => "{$name}={$value}", array_keys($environment), $environment);

    foreach ($settings as $setting) {
        array_splice($command, 1, 0, ['-d', $setting]);
    }

    return popen(implode(' ', array_map(escapeshellarg(...), ['env', ...$variables, ...$counter, ...$command])) . ' 2>&1', 'r') ?: throw new \RuntimeException('Valgrind did not start.');
}

/** @param resource $process */
function counted($process): int
{
    $output = (string) stream_get_contents($process);

    if (pclose($process) !== 0 || preg_match('/I\s+refs:\s+([\d,]+)/', $output, $found) !== 1) {
        throw new \RuntimeException("Valgrind did not count:\n{$output}");
    }

    return (int) str_replace(',', '', $found[1]);
}
