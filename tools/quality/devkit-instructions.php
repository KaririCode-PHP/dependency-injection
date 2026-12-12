<?php

declare(strict_types=1);

/*
 * The workload behind the README's Performance section, for kcode
 * perf:cachegrind (Spec 4.6 §13.4): Devkit passes the number of passes in
 * $argv[1] and counts the instructions of one steady pass. A pass resolves
 * 1,000 times a cached singleton, a transient with two dependencies and a
 * lazy ghost, on the runtime container.
 */

use KaririCode\DependencyInjection\Binding\Scope;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Tests\Fixtures\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\HeavyService;
use KaririCode\DependencyInjection\Tests\Fixtures\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixtures\SmtpMailer;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$passes = (int) ($argv[1] ?? 1);
$container = new Container();
$container->singleton(LoggerInterface::class, FileLogger::class);
$container->bind(CacheInterface::class, MemoryCache::class);
$container->bind(MailerInterface::class, SmtpMailer::class);
$container->lazy('lazy.heavy', HeavyService::class, Scope::Transient);

for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < 1000; ++$i) {
        $container->get(LoggerInterface::class);
        $container->get(MailerInterface::class);
        $container->get('lazy.heavy');
    }
}
