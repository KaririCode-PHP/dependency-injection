<?php

declare(strict_types=1);

namespace Bench;

/** A PHP-FPM of its own for one engine: OPcache starts empty and the database is a new copy. */
final class Pool
{
    /** @var resource */
    private $process;

    private readonly string $directory;

    public readonly FastCgi $client;

    /** @param list<string> $before What the command of PHP-FPM starts with, such as taskset or valgrind. */
    public function __construct(string $root, string $engine, int $workers, array $before = [], int $requests = 0)
    {
        $this->directory = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        copy("{$root}/build/shop.sqlite", "{$this->directory}/shop.sqlite");
        file_put_contents("{$this->directory}/fpm.conf", <<<CONF
            [global]
            daemonize = no
            error_log = {$this->directory}/fpm.log
            [www]
            listen = {$this->directory}/fpm.sock
            pm = static
            pm.max_children = {$workers}
            pm.max_requests = {$requests}
            clear_env = no
            CONF);
        $environment = ['BENCH_ENGINE' => $engine, 'SHOP_DATABASE' => "{$this->directory}/shop.sqlite"] + getenv();
        $this->process = proc_open([...$before, 'php-fpm', '-F', '-y', "{$this->directory}/fpm.conf"], [2 => ['file', "{$this->directory}/stderr", 'w']], $pipes, null, $environment);
        $this->client = new FastCgi("{$this->directory}/fpm.sock");
        $this->wait(fn(): bool => file_exists("{$this->directory}/fpm.sock") && \count($this->workers()) === $workers);
    }

    /** @return list<int> The process id of each worker. */
    public function workers(): array
    {
        $master = proc_get_status($this->process)['pid'];

        return array_map(intval(...), preg_split('/\s/', (string) @file_get_contents("/proc/{$master}/task/{$master}/children"), flags: PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** @param \Closure(): bool $done */
    public function wait(\Closure $done, int $seconds = 60): void
    {
        $end = microtime(true) + $seconds;

        while (! $done()) {
            proc_get_status($this->process)['running'] && microtime(true) < $end || throw new \RuntimeException("PHP-FPM is not ready:\n" . file_get_contents("{$this->directory}/stderr"));
            usleep(2_000);
        }
    }

    public function stop(): void
    {
        proc_terminate($this->process, 3);
        proc_close($this->process);
        array_map(unlink(...), glob("{$this->directory}/*"));
        rmdir($this->directory);
    }
}
