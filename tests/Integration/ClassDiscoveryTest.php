<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\ClassDiscovery\Contract\DiscoveryResult;
use KaririCode\ClassDiscovery\Core\Scanner\AttributeScanner;
use KaririCode\ClassDiscovery\Core\Scanner\DirectoryScanner;
use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
use KaririCode\DependencyInjection\Tests\Fixture\Discovery\Clock;
use KaririCode\DependencyInjection\Tests\Fixture\Discovery\LoggedClock;
use KaririCode\DependencyInjection\Tests\Fixture\Discovery\SystemClock;
use KaririCode\DependencyInjection\Tests\Fixture\Discovery\Timer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * kariricode/class-discovery → ClassDiscoveryBridge → container, runtime and
 * compiled, with the scanners of the released package (ADR-011).
 */
final class ClassDiscoveryTest extends TestCase
{
    private const array SOURCES = [__DIR__ . '/../Fixture/Discovery'];

    #[Test]
    public function aWholeScanIsAValidBatch(): void
    {
        $container = self::containerOf(new DirectoryScanner()->scan(self::SOURCES));

        self::assertEqualsCanonicalizing([Clock::class, 'timer', Timer::class], array_keys($container->bindings->all()));
        self::assertGraph($container);
    }

    #[Test]
    public function theFilteredScanFindsOnlyTheServicesAndRegistersTheSame(): void
    {
        $found = new AttributeScanner()->scanForAttributes(ClassDiscoveryBridge::ATTRIBUTES, self::SOURCES);

        self::assertEqualsCanonicalizing([LoggedClock::class, SystemClock::class, Timer::class], array_keys($found->getClasses()));
        self::assertEquals(
            self::containerOf(new DirectoryScanner()->scan(self::SOURCES))->bindings->all(),
            self::containerOf($found)->bindings->all(),
        );
    }

    #[Test]
    public function theCompiledContainerResolvesTheSameGraph(): void
    {
        $class = 'Discovered' . bin2hex(random_bytes(6));
        $path = sys_get_temp_dir() . "/{$class}.php";
        $source = self::containerOf(new AttributeScanner()->scanForAttributes(ClassDiscoveryBridge::ATTRIBUTES, self::SOURCES));

        try {
            new ContainerCompiler()->compile(source: $source->freeze(), outputPath: $path, className: $class, namespace: __NAMESPACE__);
            require $path;
        } finally {
            is_file($path) && unlink($path);
        }

        $fqcn = __NAMESPACE__ . '\\' . $class;
        $definitions = new $fqcn();
        self::assertInstanceOf(CompiledDefinitions::class, $definitions);
        $container = Container::fromCompiled($definitions);

        self::assertSame([], $container->missingRuntimeBindings());
        self::assertGraph($container);
    }

    private static function containerOf(DiscoveryResult $found): Container
    {
        $container = new Container();
        new ClassDiscoveryBridge($container)->registerFromMetadata($found->getClasses());

        return $container;
    }

    private static function assertGraph(Container $container): void
    {
        $clock = $container->get(Clock::class);

        self::assertInstanceOf(LoggedClock::class, $clock);
        self::assertInstanceOf(SystemClock::class, $clock->inner);
        self::assertSame($clock, $container->get(Clock::class));
        // #[Tagged] is repeated on SystemClock: both tags reach the container.
        self::assertSame([$clock], $container->tagged('time'));
        self::assertSame([$clock], $container->tagged('infrastructure'));

        $timer = $container->get('timer');

        self::assertInstanceOf(Timer::class, $timer);
        self::assertSame($clock, $timer->clock);
        self::assertNotSame($timer, $container->get(Timer::class));
    }
}
