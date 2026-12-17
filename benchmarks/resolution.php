<?php

declare(strict_types=1);

/**
 * Resolution micro-benchmark: runtime container vs compiled definitions.
 *
 * Usage (from the repository root, after composer install):
 *   php -d opcache.enable_cli=1 benchmarks/resolution.php [iterations]
 *
 * Reports the median of 7 runs in nanoseconds per get(). Numbers are
 * machine-specific: compare the two modes on the same machine only.
 */

use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\HeavyService;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;

require dirname(__DIR__) . '/vendor/autoload.php';

$iterations = (int) ($argv[1] ?? 200_000);

$configure = static function (Container $container): void {
    $container->singleton(LoggerInterface::class, FileLogger::class);
    $container->bind(CacheInterface::class, MemoryCache::class);
    $container->bind(MailerInterface::class, SmtpMailer::class);
    $container->bind('eager.heavy', HeavyService::class);
    $container->lazy('lazy.heavy', HeavyService::class, KaririCode\DependencyInjection\Core\Binding\Scope::Transient);
};

$runtime = new Container();
$configure($runtime);

$source = new Container();
$configure($source);
$path = sys_get_temp_dir() . '/kdi-bench-' . getmypid() . '.php';
new ContainerCompiler()->compile($source->freeze(), $path, 'BenchServices', 'KaririCode\\DependencyInjection\\Bench');
require $path;
unlink($path);
$definitions = (static function (string $class): CompiledDefinitions {
    $instance = new $class();
    assert($instance instanceof CompiledDefinitions);

    return $instance;
})('KaririCode\\DependencyInjection\\Bench\\BenchServices');
$compiled = Container::fromCompiled($definitions);

$scenarios = [
    'singleton (cached)' => LoggerInterface::class,
    'transient, 2 deps (SmtpMailer)' => MailerInterface::class,
    'transient, no deps (eager)' => 'eager.heavy',
    'transient lazy ghost (uninitialised)' => 'lazy.heavy',
];

$measure = static function (Container $container, string $id) use ($iterations): float {
    $container->get($id);
    $runs = [];

    for ($run = 0; $run < 7; ++$run) {
        $start = hrtime(true);

        for ($i = 0; $i < $iterations; ++$i) {
            $container->get($id);
        }

        $runs[] = (hrtime(true) - $start) / $iterations;
    }

    sort($runs);

    return $runs[3];
};

printf(
    "PHP %s | opcache.enable_cli=%s | JIT=%s | %d iterations x 7 runs (median)\n\n",
    PHP_VERSION,
    ini_get('opcache.enable_cli') ?: '0',
    ini_get('opcache.jit') ?: 'off',
    $iterations
);
printf("%-38s %12s %12s %8s\n", 'scenario', 'runtime ns', 'compiled ns', 'ratio');

foreach ($scenarios as $label => $id) {
    $dynamic = $measure($runtime, $id);
    $static = $measure($compiled, $id);
    printf("%-38s %12.1f %12.1f %7.2fx\n", $label, $dynamic, $static, $dynamic / $static);
}
