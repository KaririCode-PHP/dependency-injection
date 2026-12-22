<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Integration;

use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
use KaririCode\DependencyInjection\Exception\UnnamedMetadataException;
use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
use KaririCode\DependencyInjection\Tests\Fixture\AuthMiddleware;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\ConflictingLifecycleService;
use KaririCode\DependencyInjection\Tests\Fixture\CorsMiddleware;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\DecoratorWithoutInner;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\HeavyService;
use KaririCode\DependencyInjection\Tests\Fixture\InterfaceBoundLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LifecycleOnInterface;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\OrphanLazyService;
use KaririCode\DependencyInjection\Tests\Fixture\RequestContext;
use KaririCode\DependencyInjection\Tests\Fixture\SingletonService;
use KaririCode\DependencyInjection\Tests\Fixture\TimestampLogger;
use KaririCode\DependencyInjection\Tests\Fixture\TransientHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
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

    #[Test]
    public function registersLifecycleTagsAndLaziness(): void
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

    #[Test]
    public function customIdMakesTheClassNameAnAlias(): void
    {
        $this->bridge->registerFromClassNames([CustomLogger::class]);

        self::assertInstanceOf(CustomLogger::class, $this->container->get('custom.logger'));
        self::assertSame($this->container->get('custom.logger'), $this->container->get(CustomLogger::class));
    }

    #[Test]
    public function typeIdDoesNotAliasTheConcreteClass(): void
    {
        $this->bridge->registerFromClassNames([InterfaceBoundLogger::class, CachingLogger::class]);

        self::assertInstanceOf(CachingLogger::class, $this->container->get(LoggerInterface::class));
        self::assertFalse($this->container->bindings->has(InterfaceBoundLogger::class));
        self::assertInstanceOf(InterfaceBoundLogger::class, $this->container->get(InterfaceBoundLogger::class));
    }

    #[Test]
    public function decoratorOnlyClassesAreRegistered(): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $this->bridge->registerFromClassNames([TimestampLogger::class, CachingLogger::class]);

        $logger = $this->container->get(LoggerInterface::class);

        self::assertInstanceOf(TimestampLogger::class, $logger);
        self::assertInstanceOf(CachingLogger::class, $logger->inner);
    }

    #[Test]
    public function acceptsDuckTypedDiscoveryMetadata(): void
    {
        $this->bridge->registerFromMetadata([
            (object) ['name' => SingletonService::class],
            (object) ['className' => TransientHandler::class],
            RequestContext::class,
        ]);

        self::assertTrue($this->container->bindings->has(SingletonService::class));
        self::assertTrue($this->container->bindings->has(TransientHandler::class));
        self::assertTrue($this->container->bindings->has(RequestContext::class));
    }

    #[Test]
    public function refusesMetadataThatNamesNoClass(): void
    {
        try {
            $this->bridge->registerFromMetadata([SingletonService::class, (object) ['unrelated' => true]]);
            self::fail('The entry must be refused.');
        } catch (UnnamedMetadataException $exception) {
            self::assertSame(3163, $exception->getCode());
            self::assertSame('stdClass', $exception->type);
        }

        self::assertSame([], $this->container->bindings->all());
    }

    /** @return iterable<string, array{list<string>, int}> */
    public static function refusedClasses(): iterable
    {
        yield 'two lifecycles' => [[ConflictingLifecycleService::class], 3160];
        yield 'a class that does not exist' => [['Missing\\Service'], 3161];
        yield '#[Lazy] without a lifecycle' => [[OrphanLazyService::class], 3162];
        yield 'an id bound in the container' => [[InterfaceBoundLogger::class], 3100];
        yield 'an id bound earlier in the batch' => [[RequestContext::class, RequestContext::class], 3100];
        yield 'a lifecycle on an interface' => [[LifecycleOnInterface::class], 3101];
        yield 'a decorator listed twice' => [[CachingLogger::class], 3106];
        yield 'a decorator that takes no inner service' => [[DecoratorWithoutInner::class], 3106];
    }

    /** @param list<string> $refused */
    #[Test]
    #[DataProvider('refusedClasses')]
    public function aRefusedBatchLeavesTheContainerUnchanged(array $refused, int $code): void
    {
        $this->container->singleton(LoggerInterface::class, FileLogger::class);
        $before = $this->container->bindings->all();

        try {
            $this->bridge->registerFromClassNames([SingletonService::class, CachingLogger::class, ...$refused]);
            self::fail('The batch must be refused.');
        } catch (DependencyInjectionException $exception) {
            self::assertSame($code, $exception->getCode());
        }

        self::assertSame($before, $this->container->bindings->all());
        self::assertSame([], $this->container->freeze()->decorators->all());
    }

    #[Test]
    public function aFrozenContainerRefusesTheBatch(): void
    {
        $this->container->bindings->freeze();

        try {
            $this->bridge->registerFromClassNames([CachingLogger::class, SingletonService::class]);
            self::fail('The batch must be refused.');
        } catch (BindingException $exception) {
            self::assertSame(3102, $exception->getCode());
            self::assertSame(SingletonService::class, $exception->serviceId);
        }

        self::assertSame([], $this->container->freeze()->decorators->all());
    }

    #[Test]
    public function attributesListsEveryClassAttributeOfThePackage(): void
    {
        $declared = [];

        foreach (glob(\dirname(__DIR__, 3) . '/src/Attribute/*.php') ?: [] as $file) {
            $class = 'KaririCode\\DependencyInjection\\Attribute\\' . basename($file, '.php');
            self::assertTrue(class_exists($class), $class);
            $flags = new \ReflectionClass($class)->getAttributes(\Attribute::class)[0]->newInstance()->flags;

            if (0 !== ($flags & \Attribute::TARGET_CLASS)) {
                $declared[] = $class;
            }
        }

        self::assertEqualsCanonicalizing($declared, ClassDiscoveryBridge::ATTRIBUTES);
    }
}
