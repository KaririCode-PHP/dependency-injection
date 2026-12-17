<?php

declare(strict_types=1);

/*
 * The workload behind the README's Performance section, for kcode
 * perf:cachegrind (Specification 4.8.1 §13.4, E-078): Devkit passes the
 * number of passes in $argv[1] and counts the instructions of one steady
 * pass. A pass resolves 1,000 times a cached singleton, a transient with two
 * dependencies and a lazy ghost, on the runtime container. It reads every
 * result (E-094), and a run whose count of resolved services differs from
 * the expected one fails (ADR-010).
 */

use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\HeavyService;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// container, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_RESOLUTIONS = 1_000;

$passes = (int) ($argv[1] ?? 1);
$container = new Container();
$container->singleton(LoggerInterface::class, FileLogger::class);
$container->bind(CacheInterface::class, MemoryCache::class);
$container->bind(MailerInterface::class, SmtpMailer::class);
$container->lazy('lazy.heavy', HeavyService::class, Scope::Transient);

$resolved = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < LANE_RESOLUTIONS; ++$i) {
        // instanceof reads a lazy ghost's class without initializing it.
        $resolved += (int) ($container->get(LoggerInterface::class) instanceof FileLogger);
        $resolved += (int) ($container->get(MailerInterface::class) instanceof SmtpMailer);
        $resolved += (int) ($container->get('lazy.heavy') instanceof HeavyService);
    }
}

if ($resolved !== $passes * LANE_RESOLUTIONS * 3) {
    fwrite(STDERR, sprintf("The lane resolved %d of %d services.\n", $resolved, $passes * LANE_RESOLUTIONS * 3));
    exit(1);
}
