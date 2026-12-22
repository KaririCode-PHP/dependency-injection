<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Integration\Console\CompileContainerCommand;
use KaririCode\DependencyInjection\Integration\DiscoveredContainer;
use KaririCode\DependencyInjection\Tests\Fixture\Application\Reminder;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\Discovery\Clock;
use KaririCode\DependencyInjection\Tests\Fixture\Discovery\LoggedClock;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** An application boots the same way before and after container:compile (ADR-014). */
final class DiscoveredContainerTest extends TestCase
{
    private const array DIRECTORIES = [__DIR__ . '/../Fixture/Discovery', __DIR__ . '/../Fixture/Application'];

    private DiscoveredContainer $discovered;

    protected function setUp(): void
    {
        $name = 'Discovered' . bin2hex(random_bytes(6));
        $this->discovered = new DiscoveredContainer(directories: self::DIRECTORIES, file: sys_get_temp_dir() . "/{$name}.php", className: $name);
    }

    protected function tearDown(): void
    {
        is_file($this->discovered->file) && unlink($this->discovered->file);
    }

    #[Test]
    public function theCompiledApplicationHasTheGraphOfTheScannedOne(): void
    {
        $scanned = $this->boot();
        self::assertGraph($scanned);
        self::assertArrayHasKey(Reminder::class, $scanned->bindings->all());

        $output = new BufferedOutput();
        self::assertSame(ExitCode::Success, $this->compile($scanned, $output));
        self::assertStringContainsString($this->discovered->file, $output->fetch());

        $compiled = $this->boot();
        self::assertGraph($compiled);
        self::assertSame([LoggerInterface::class], array_keys($compiled->bindings->all()), 'only what the application binds');
        self::assertSame([], $compiled->missingRuntimeBindings());
    }

    #[Test]
    public function aCompiledApplicationCompilesAgainFromANewScan(): void
    {
        $this->compile($this->boot());
        $first = (string) file_get_contents($this->discovered->file);

        self::assertSame(ExitCode::Success, $this->compile($this->boot()));
        self::assertSame($first, file_get_contents($this->discovered->file));
    }

    #[Test]
    public function aBrokenGraphIsReportedAndNothingIsWritten(): void
    {
        $output = new BufferedOutput();

        $result = $this->compile($this->discovered->load(), $output);

        self::assertSame(ExitCode::Failure, $result);
        self::assertStringContainsString('[DI_3134]', $output->fetch());
        self::assertFileDoesNotExist($this->discovered->file);
    }

    /** What config/container.php of an application does. */
    private function boot(): Container
    {
        $container = $this->discovered->load();
        $container->singleton(LoggerInterface::class, static fn(): FileLogger => new FileLogger());
        $container->instance(CacheInterface::class, new MemoryCache());
        $container->when(Reminder::class)->needs(LoggerInterface::class)->give(CustomLogger::class);

        return $container;
    }

    private function compile(Container $container, BufferedOutput $output = new BufferedOutput()): ExitCode
    {
        return Resolve::typed($container, CompileContainerCommand::class)->execute(new ArrayInput([]), $output);
    }

    private static function assertGraph(Container $container): void
    {
        $reminder = Resolve::typed($container, Reminder::class);

        self::assertSame($reminder, $container->get(Reminder::class));
        self::assertInstanceOf(LoggedClock::class, $reminder->timer->clock);
        self::assertSame($container->get(Clock::class), $reminder->timer->clock);
        self::assertInstanceOf(CustomLogger::class, $reminder->logger, 'the contextual binding of the application');
        self::assertSame($container->get(CacheInterface::class), $reminder->cache);
        self::assertInstanceOf(FileLogger::class, $container->get(LoggerInterface::class));
    }
}
