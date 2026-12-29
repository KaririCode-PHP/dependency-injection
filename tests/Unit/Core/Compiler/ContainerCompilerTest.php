<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Compiler;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\CompilationException;
use KaririCode\DependencyInjection\Tests\Fixture\CacheInterface;
use KaririCode\DependencyInjection\Tests\Fixture\ConfiguredService;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\MemoryCache;
use KaririCode\DependencyInjection\Tests\Fixture\Mode;
use KaririCode\DependencyInjection\Tests\Fixture\RedisCache;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithConstantDefaults;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithInheritedConstants;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithInterfaceDefault;
use KaririCode\DependencyInjection\Tests\Fixture\ServiceWithObjectDefault;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;
use KaririCode\DependencyInjection\Tests\Support\Compile;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContainerCompilerTest extends TestCase
{
    private ContainerCompiler $compiler;

    protected function setUp(): void
    {
        $this->compiler = new ContainerCompiler();
    }

    #[Test]
    public function outputIsDeterministicAndParseable(): void
    {
        $code = $this->compiler->generate($this->configured()->freeze(), 'Services', 'App\\Compiled');

        self::assertSame($code, $this->compiler->generate($this->configured()->freeze(), 'Services', 'App\\Compiled'));
        self::assertNotSame([], token_get_all($code, TOKEN_PARSE));
        self::assertStringContainsString('final class Services implements CompiledBindings', $code);
        self::assertStringContainsString('namespace App\\Compiled;', $code);
    }

    #[Test]
    public function classBindingsBecomeDirectInstantiation(): void
    {
        $code = $this->compiler->generate($this->configured()->freeze());

        self::assertStringContainsString('$service = new \\' . SmtpMailer::class . '(', $code);
        self::assertStringContainsString("return \$s['" . LoggerInterface::class . "'] = new \\", str_replace('\\\\', '\\', $code));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function runtimeOnlyDefinitionsAreListed(): void
    {
        $container = new Container();
        $container->singleton('clock', static fn(): SimpleService => new SimpleService());
        $container->register(new Binding('prebuilt', new SimpleService()));
        $container->when(RedisCache::class)->needs(LoggerInterface::class)->give(static fn(): CustomLogger => new CustomLogger());

        $code = $this->compiler->generate($container->freeze());

        self::assertMatchesRegularExpression("/RUNTIME_BINDINGS = \\[\\s*'clock',\\s*'prebuilt',/", $code);
        self::assertStringContainsString("=> ['" . str_replace('\\', '\\\\', LoggerInterface::class) . "']", $code);
    }

    #[Test]
    public function argumentsThatCannotBeExpressedFallBackToAutowiring(): void
    {
        $container = new Container();
        $container->bind(ServiceWithInterfaceDefault::class);
        $container->bind(ServiceWithObjectDefault::class);
        $container->bind(RedisCache::class);
        $container->when(RedisCache::class)->needs(LoggerInterface::class)->give(static fn(): CustomLogger => new CustomLogger());

        $code = str_replace('\\\\', '\\', $this->compiler->generate($container->freeze()));

        self::assertStringContainsString('$c->autowire(\\' . ServiceWithInterfaceDefault::class . '::class, "\x02", self::NEEDS)', $code);
        self::assertMatchesRegularExpression('/new \\\\' . preg_quote(ServiceWithObjectDefault::class, '/') . '\(\s*\(\$c->direct \? /', $code, 'the class of the default can be built, so it is');
        self::assertStringContainsString('$c->autowire(\\' . RedisCache::class . '::class, "\x01", self::NEEDS)', $code);
    }

    #[Test]
    public function defaultsKeepConstantsAndEnumCases(): void
    {
        $container = new Container();
        $container->bind(ConfiguredService::class);

        $code = $this->compiler->generate($container->freeze());

        self::assertStringContainsString('\\' . ConfiguredService::class . '::DEFAULT_NAME', $code);
        self::assertStringContainsString('\\' . Mode::class . '::Fast', $code);
        self::assertStringContainsString("['retries' => 3]", $code);
        self::assertStringContainsString('\\PHP_INT_MAX', $code);
    }

    #[Test]
    public function aConstantIsNamedWhereItCanBeReadAndWrittenAsItsValueElsewhere(): void
    {
        $configure = static fn(Container $c) => $c->bind(ServiceWithConstantDefaults::class);
        $container = new Container();
        $configure($container);

        $arguments = implode(', ', [
            "'private'",
            '3',
            '\\' . ServiceWithInheritedConstants::class . '::REGION',
            '\\' . ConfiguredService::class . '::DEFAULT_NAME',
            '\\KaririCode\\DependencyInjection\\Tests\\Fixture\\CHANNEL',
            '\\PHP_INT_SIZE',
            '\\DIRECTORY_SEPARATOR',
        ]);
        self::assertStringContainsString(
            'new \\' . ServiceWithConstantDefaults::class . "({$arguments})",
            $this->compiler->generate($container->freeze()),
        );
        self::assertEquals(
            $container->get(ServiceWithConstantDefaults::class),
            Compile::container($configure)->get(ServiceWithConstantDefaults::class),
        );
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function rejectsInvalidClassAndNamespaceNames(): void
    {
        foreach ([['Bad-Name', 'App'], ['1Class', 'App'], ['Valid', 'Bad\\'], ['Valid', '\\Leading']] as [$class, $namespace]) {
            try {
                $this->compiler->generate(new Container()->freeze(), $class, $namespace);
                self::fail("{$namespace}\\{$class} must be rejected.");
            } catch (CompilationException $exception) {
                self::assertSame(3131, $exception->getCode());
            }
        }
    }

    #[Test]
    public function compileWritesAtomicallyIntoNewDirectories(): void
    {
        $directory = sys_get_temp_dir() . '/kariricode-di-' . bin2hex(random_bytes(6));
        $path = $directory . '/nested/CompiledServices.php';

        try {
            $this->compiler->compile($this->configured()->freeze(), $path);

            self::assertFileExists($path);
            self::assertSame([], glob($directory . '/nested/*.tmp') ?: []);
        } finally {
            @unlink($path);
            @rmdir($directory . '/nested');
            @rmdir($directory);
        }
    }

    /** A limit on the size of a file stops the write part-way, as a full disk does. */
    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    #[RequiresPhpExtension('pcntl')]
    #[RequiresPhpExtension('posix')]
    public function aWriteThatStopsPartWayKeepsTheOldFileAndLeavesNoOther(): void
    {
        $path = sys_get_temp_dir() . '/kariricode-di-' . bin2hex(random_bytes(6)) . '.php';
        file_put_contents($path, '<?php // old');
        $source = $this->configured()->freeze();
        $limits = posix_getrlimit(POSIX_RLIMIT_FSIZE);
        self::assertIsArray($limits);
        [$soft, $hard] = array_map(static fn(int|string $limit): int => \is_int($limit) ? $limit : POSIX_RLIMIT_INFINITY, array_values($limits));
        pcntl_signal(SIGXFSZ, SIG_IGN);
        posix_setrlimit(POSIX_RLIMIT_FSIZE, 1024, $hard);

        try {
            @$this->compiler->compile($source, $path);
            self::fail('The write must be refused.');
        } catch (CompilationException $exception) {
            self::assertSame(3130, $exception->getCode());
            self::assertStringContainsString('cannot write temporary file', $exception->getMessage());
        } finally {
            posix_setrlimit(POSIX_RLIMIT_FSIZE, $soft, $hard);
            pcntl_signal(SIGXFSZ, SIG_DFL);
            $files = glob($path . '*') ?: [];
            $content = file_get_contents($path);
            array_map(unlink(...), $files);
        }

        self::assertSame([$path], $files);
        self::assertSame('<?php // old', $content);
    }

    private function configured(): Container
    {
        $container = new Container();
        $container->singleton(LoggerInterface::class, FileLogger::class);
        $container->bind(CacheInterface::class, MemoryCache::class);
        $container->bind(MailerInterface::class, SmtpMailer::class);
        $container->bind('mailer', MailerInterface::class);

        return $container;
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function reservedWordClassNameIsCaughtByTheSyntaxCheck(): void
    {
        $container = new Container();
        $container->bind(SimpleService::class);

        $this->expectException(CompilationException::class);
        $this->expectExceptionCode(3133);
        $this->expectExceptionMessage('Generated code failed the syntax check on line');

        $this->compiler->generate($container->freeze(), 'class');
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function parentPathThatIsAFileIsRejectedWithoutWarnings(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'kdi');

        try {
            $this->expectException(CompilationException::class);
            $this->expectExceptionCode(3130);
            $this->expectExceptionMessage('parent path exists and is not a directory');

            $this->compiler->compile(new Container()->freeze(), $file . '/Compiled.php');
        } finally {
            unlink($file);
        }
    }
}
