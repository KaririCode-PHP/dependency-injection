<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Integration;

use KaririCode\DependencyInjection\Binding\Scope;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\AttributeException;
use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
use KaririCode\DependencyInjection\Tests\Fixtures\AuthMiddleware;
use KaririCode\DependencyInjection\Tests\Fixtures\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\ConflictingLifecycleService;
use KaririCode\DependencyInjection\Tests\Fixtures\CorsMiddleware;
use KaririCode\DependencyInjection\Tests\Fixtures\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\HeavyService;
use KaririCode\DependencyInjection\Tests\Fixtures\InterfaceBoundLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\OrphanLazyService;
use KaririCode\DependencyInjection\Tests\Fixtures\RequestContext;
use KaririCode\DependencyInjection\Tests\Fixtures\SingletonService;
use KaririCode\DependencyInjection\Tests\Fixtures\TimestampLogger;
use KaririCode\DependencyInjection\Tests\Fixtures\TransientHandler;
use PHPUnit\Framework\TestCase;

final class ClassDiscoveryBridgeTest extends TestCase
{
    private Container $container;
    private ClassDiscoveryBridge $bridge;

    protected function setUp(): void
    {
        $this->container = new Container();
        $this->bridge = new ClassDiscoveryBridge($this->container);
    }

    public function testRegistersLifecycleTagsAndLaziness(): void
    {
        $this->bridge->registerFromClassNames([
            SingletonService::class,
            RequestContext::class,
            TransientHandler::class,
            AuthMiddleware::class,
            CorsMiddleware::class,
            HeavyService::class,
        ]);
        $registry = $this->container->bindings;

        self::assertSame(Scope::Singleton, $registry->find(SingletonService::class)?->scope);
        self::assertSame('request', $registry->find(RequestContext::class)?->scopeName);
        self::assertSame(Scope::Transient, $registry->find(TransientHandler::class)?->scope);
        self::assertSame([AuthMiddleware::class, CorsMiddleware::class], $registry->tagged('middleware'));
        self::assertTrue($registry->find(HeavyService::class)?->lazy);
        self::assertSame($this->container->get(SingletonService::class), $this->container->get(SingletonService::class));
    }

    public function testCustomIdMakesTheClassNameAnAlias(): void
    {
        $this->bridge->registerFromClassNames([CustomLogger::class]);

        self::assertInstanceOf(CustomLogger::class, $this->container->get('custom.logger'));
        self::assertSame($this->container->get('custom.logger'), $this->container->get(CustomLogger::class));
    }

    public function testTypeIdDoesNotAliasTheConcreteClass(): void
    {
        $this->bridge->registerFromClassNames([InterfaceBoundLogger::class, CachingLogger::class]);

        self::assertInstanceOf(CachingLogger::class, $this->container->get(LoggerInterface::class));
        self::assertFalse($this->container->bindings->has(InterfaceBoundLogger::class));
        self::assertInstanceOf(InterfaceBoundLogger::class, $this->container->get(InterfaceBoundLogger::class));
    }

    public function testDecoratorOnlyClassesAreRegistered(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->bridge->registerFromClassNames([TimestampLogger::class, CachingLogger::class]);

        $logger = $this->container->get(LoggerInterface::class);

        self::assertInstanceOf(TimestampLogger::class, $logger);
        self::assertInstanceOf(CachingLogger::class, $logger->inner);
    }

    public function testAcceptsDuckTypedDiscoveryMetadata(): void
    {
        $this->bridge->registerFromMetadata([
            (object) ['name' => SingletonService::class],
            (object) ['className' => TransientHandler::class],
            (object) ['unrelated' => true],
            RequestContext::class,
        ]);

        self::assertTrue($this->container->bindings->has(SingletonService::class));
        self::assertTrue($this->container->bindings->has(TransientHandler::class));
        self::assertTrue($this->container->bindings->has(RequestContext::class));
    }

    public function testRejectsInvalidAttributeCombinations(): void
    {
        $cases = [
            ConflictingLifecycleService::class => 3160,
            'Missing\\Service' => 3161,
            OrphanLazyService::class => 3162,
        ];

        foreach ($cases as $class => $code) {
            try {
                $this->bridge->registerFromClassNames([$class]);
                self::fail("{$class} must be rejected.");
            } catch (AttributeException $exception) {
                self::assertSame($code, $exception->getCode(), $class);
            }
        }
    }
}
