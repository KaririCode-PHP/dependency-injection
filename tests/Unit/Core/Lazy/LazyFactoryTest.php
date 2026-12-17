<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Lazy;

use KaririCode\DependencyInjection\Core\Lazy\LazyFactory;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\ReadonlyReport;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LazyFactoryTest extends TestCase
{
    private LazyFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new LazyFactory();
    }

    #[Test]
    public function lazyConstructDefersArgumentsAndConstructor(): void
    {
        $calls = 0;
        $logger = new FileLogger();
        $report = $this->factory->lazyConstruct(ReadonlyReport::class, static function () use (&$calls, $logger): array {
            ++$calls;

            return [$logger];
        });

        self::assertSame(0, $calls);
        self::assertTrue($this->factory->isLazy($report));
        self::assertSame($logger, $report->logger);
        self::assertSame(1, $calls);
        self::assertFalse($this->factory->isLazy($report));
    }

    #[Test]
    public function lazyConstructHandlesClassesWithoutConstructor(): void
    {
        $service = $this->factory->lazyConstruct(SimpleService::class, static fn(): array => []);

        self::assertSame('simple', $service->name);
    }

    #[Test]
    public function ghostKeepsIdentity(): void
    {
        $ghost = $this->factory->ghost(SimpleService::class, static function (SimpleService $service): void {
            $service->name = 'initialised';
        });

        self::assertSame($ghost, $this->factory->initialize($ghost));
        self::assertSame('initialised', $ghost->name);
    }

    #[Test]
    public function proxyDelegatesToTheFactoryResult(): void
    {
        $proxy = $this->factory->proxy(SimpleService::class, static function (): SimpleService {
            $real = new SimpleService();
            $real->name = 'real';

            return $real;
        });

        self::assertTrue($this->factory->isLazy($proxy));
        self::assertSame('real', $proxy->name);
    }
}
