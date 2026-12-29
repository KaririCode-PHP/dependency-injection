<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Integration;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Tests\Fixture\AuditLogger;
use KaririCode\DependencyInjection\Tests\Fixture\AuthMiddleware;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\CachingLogger;
use KaririCode\DependencyInjection\Tests\Fixture\ConfiguredService;
use KaririCode\DependencyInjection\Tests\Fixture\CorsMiddleware;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\Mode;
use KaririCode\DependencyInjection\Tests\Fixture\NotificationService;
use KaririCode\DependencyInjection\Tests\Fixture\NullableDependencies;
use KaririCode\DependencyInjection\Tests\Fixture\ReadonlyReport;
use KaririCode\DependencyInjection\Tests\Fixture\RedisCache;
use KaririCode\DependencyInjection\Tests\Fixture\RequestContext;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceA;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceB;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithObjectDefault;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;
use KaririCode\DependencyInjection\Tests\Fixture\VariadicHandler;
use KaririCode\DependencyInjection\Tests\Support\Resolve;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The compiled container must behave exactly like the runtime one.
 */
final class CompiledContainerTest extends TestCase
{
    private string $directory;
    private ?CompiledDefinitions $definitions = null;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kariricode-di-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    #[Test]
    public function sharedTransientAndAliasSemantics(): void
    {
        $container = $this->compiled(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->bind(CacheInterface::class, MemoryCache::class);
            $c->bind(MailerInterface::class, SmtpMailer::class);
            $c->bind('mailer', MailerInterface::class);
        });

        $logger = $container->get(LoggerInterface::class);
        $first = Resolve::typed($container, SmtpMailer::class, MailerInterface::class);

        self::assertSame($logger, $container->get(LoggerInterface::class));
        self::assertArrayHasKey(LoggerInterface::class, $container->singletons);
        self::assertNotSame($first, $container->get(MailerInterface::class));
        self::assertSame($logger, $first->logger);
        self::assertInstanceOf(SmtpMailer::class, $container->get('mailer'));
        self::assertTrue($container->has('mailer'));
        self::assertSame([], $container->bindings->all());
    }

    #[Test]
    public function scopedLazyDecoratedAndTaggedServices(): void
    {
        $container = $this->compiled(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->decorate(LoggerInterface::class, CachingLogger::class, 10);
            $c->scoped(RequestContext::class);
            $c->lazy(ReadonlyReport::class);
            $c->singleton('mw.auth', AuthMiddleware::class);
            $c->singleton('mw.cors', CorsMiddleware::class);
            $c->tag('mw.auth', 'middleware');
            $c->tag('mw.cors', 'middleware');
        });

        self::assertInstanceOf(CachingLogger::class, $container->get(LoggerInterface::class));

        $container->beginScope('request');
        $context = $container->get(RequestContext::class);
        self::assertSame($context, $container->get(RequestContext::class));
        $container->endScope('request');

        $report = Resolve::typed($container, ReadonlyReport::class);
        self::assertTrue(new \ReflectionClass($report)->isUninitializedLazyObject($report));
        self::assertInstanceOf(CachingLogger::class, $report->logger);

        $middleware = array_map(get_debug_type(...), $container->tagged('middleware'));
        self::assertSame([AuthMiddleware::class, CorsMiddleware::class], $middleware);
    }

    #[Test]
    public function injectContextualAndDefaultsAreCompiled(): void
    {
        $container = $this->compiled(static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->bind(CacheInterface::class, MemoryCache::class);
            $c->singleton('mailer.primary', SmtpMailer::class);
            $c->bind(NotificationService::class);
            $c->bind(RedisCache::class);
            $c->when(RedisCache::class)->needs(LoggerInterface::class)->give(CustomLogger::class);
            $c->bind(ConfiguredService::class);
            $c->bind(ServiceWithObjectDefault::class);
        });

        $notification = Resolve::typed($container, NotificationService::class);
        $configured = Resolve::typed($container, ConfiguredService::class);

        self::assertSame($container->get('mailer.primary'), $notification->mailer);
        self::assertInstanceOf(MemoryCache::class, $notification->cache);
        self::assertInstanceOf(CustomLogger::class, Resolve::typed($container, RedisCache::class)->logger);
        self::assertSame(['kariri', Mode::Fast, ['retries' => 3], \PHP_INT_MAX], [
            $configured->name, $configured->mode, $configured->options, $configured->max,
        ]);
        self::assertInstanceOf(SimpleService::class, Resolve::typed($container, ServiceWithObjectDefault::class)->service);
    }

    #[Test]
    public function runtimeOnlyDefinitionsMustBeRegisteredAgain(): void
    {
        $container = $this->compiled(static function (Container $c): void {
            $c->singleton('clock', static fn(): SimpleService => new SimpleService());
            $c->register(new Binding('prebuilt', new SimpleService()));
            $c->when(RedisCache::class)->needs(LoggerInterface::class)->give(static fn(): CustomLogger => new CustomLogger());
        });

        self::assertSame(['clock', 'prebuilt'], $container->missingRuntimeBindings());
        self::assertSame([RedisCache::class => [LoggerInterface::class]], $this->definitions?->runtimeContextualBindings());

        try {
            $container->get('clock');
            self::fail('Runtime-only binding must be missing until registered again.');
        } catch (NotFoundException $exception) {
            self::assertSame('clock', $exception->serviceId);
        }

        $container->singleton('clock', static fn(): SimpleService => new SimpleService());
        self::assertSame(['prebuilt'], $container->missingRuntimeBindings());
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aCycleThroughAFactoryIsDetectedAtRunTime(): void
    {
        $factory = static function (Container $c): ServiceB {
            $a = $c->get(ServiceA::class);
            self::assertInstanceOf(ServiceA::class, $a);

            return new ServiceB($a);
        };
        $container = $this->compiled(static function (Container $c) use ($factory): void {
            $c->bind(ServiceA::class);
            $c->bind(ServiceB::class, $factory);
        });
        $container->bind(ServiceB::class, $factory);

        $this->expectException(CircularDependencyException::class);

        $container->get(ServiceA::class);
    }

    #[Test]
    public function instanceOverridesCompiledDefinitions(): void
    {
        $container = $this->compiled(static fn(Container $c) => $c->singleton(LoggerInterface::class, FileLogger::class));
        $override = new CustomLogger();
        $container->instance(LoggerInterface::class, $override);

        self::assertSame($override, $container->get(LoggerInterface::class));
    }

    #[Test]
    public function idsWithSpecialCharactersSurviveCompilation(): void
    {
        $id = "we'ird\\id \"quoted\"";
        $container = $this->compiled(static fn(Container $c) => $c->singleton($id, SimpleService::class));

        self::assertInstanceOf(SimpleService::class, $container->get($id));
    }

    #[Test]
    public function compiledAndRuntimeContainersResolveTheSameGraph(): void
    {
        $configure = static function (Container $c): void {
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->bind(CacheInterface::class, MemoryCache::class);
            $c->bind(MailerInterface::class, SmtpMailer::class);
            $c->bind(RedisCache::class);
            $c->when(RedisCache::class)->needs(LoggerInterface::class)->give(CustomLogger::class);
            $c->decorate(LoggerInterface::class, AuditLogger::class);
        };

        $runtime = new Container();
        $configure($runtime);
        $compiled = $this->compiled($configure);

        foreach ([LoggerInterface::class, CacheInterface::class, MailerInterface::class, RedisCache::class] as $id) {
            self::assertSame(get_debug_type($runtime->get($id)), get_debug_type($compiled->get($id)), $id);
        }
    }

    /** @param \Closure(Container): mixed $configure */
    private function compiled(\Closure $configure): Container
    {
        $source = new Container();
        $configure($source);

        $class = 'Compiled' . bin2hex(random_bytes(6));
        $namespace = 'KaririCode\\DependencyInjection\\Tests\\Compiled';
        $path = $this->directory . '/' . $class . '.php';

        new ContainerCompiler()->compile($source->freeze(), $path, $class, $namespace);
        require $path;

        $fqcn = $namespace . '\\' . $class;
        $definitions = new $fqcn();
        self::assertInstanceOf(CompiledDefinitions::class, $definitions);
        $this->definitions = $definitions;

        return Container::fromCompiled($definitions);
    }

    #[Test]
    public function nullableVariadicAndUnboundConcreteDependenciesCompileToDirectCalls(): void
    {
        $container = $this->compiled(static function (Container $c): void {
            $c->bind(LoggerInterface::class, FileLogger::class);
            $c->bind(VariadicHandler::class);
            $c->bind(NullableDependencies::class);
        });
        $code = (string) file_get_contents((string) (glob($this->directory . '/*.php') ?: [''])[0]);

        self::assertStringContainsString('new \\' . VariadicHandler::class . '()', $code);
        self::assertStringContainsString("\$c->get('" . str_replace('\\', '\\\\', SimpleService::class) . "')", $code);
        self::assertSame([], Resolve::typed($container, VariadicHandler::class)->loggers);

        $service = Resolve::typed($container, NullableDependencies::class);
        self::assertNull($service->mailer);
        self::assertNull($service->label);
        self::assertInstanceOf(SimpleService::class, $service->simple);
    }

    #[Test]
    public function enumListDefaultsAreExportedFaithfully(): void
    {
        $container = $this->compiled(static fn(Container $c) => $c->bind(ConfiguredService::class));

        self::assertSame([Mode::Fast, Mode::Safe], Resolve::typed($container, ConfiguredService::class)->modes);
    }
}
