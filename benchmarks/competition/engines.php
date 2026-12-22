<?php

declare(strict_types=1);

/**
 * One adapter per container, each set up as its documentation recommends for
 * production: compiled where the package compiles, registered on every boot
 * where it does not. `prepare` runs once, as a deployment does, and `load`
 * takes what it left in every process; neither is measured.
 */

namespace Bench;

use Illuminate\Container\Container as LaravelContainer;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use League\Container\Container as LeagueContainer;
use Nette\DI\Compiler;
use Nette\DI\ContainerLoader;
use Pimple\Container as PimpleContainer;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;

interface Engine
{
    public function prepare(string $directory): void;

    public function load(string $directory): void;

    /** What one request does before it asks for a service. */
    public function boot(): object;

    public function get(object $container, string $class): object;

    /** A new object on each call; null when the package has no such lifetime for a whole chain. */
    public function fresh(object $container, string $class): ?object;
}

final class KaririCodeEngine implements Engine
{
    public static function register(Container $container): Container
    {
        foreach (graph() as $class => $_) {
            isShared($class) ? $container->singleton($class) : $container->bind($class);
        }

        return $container;
    }

    public function prepare(string $directory): void
    {
        new ContainerCompiler()->compile(self::register(new Container())->freeze(), $directory . '/kariricode.php', 'Compiled', 'Bench\\KaririCode');
    }

    public function load(string $directory): void
    {
        require $directory . '/kariricode.php';
    }

    public function boot(): object
    {
        return Container::fromCompiled(new KaririCode\Compiled());
    }

    public function get(object $container, string $class): object
    {
        return $container->get($class);
    }

    public function fresh(object $container, string $class): object
    {
        return $container->get($class);
    }
}

final class KaririCodeRuntimeEngine implements Engine
{
    public function prepare(string $directory): void {}

    public function load(string $directory): void {}

    public function boot(): object
    {
        return KaririCodeEngine::register(new Container());
    }

    public function get(object $container, string $class): object
    {
        return $container->get($class);
    }

    public function fresh(object $container, string $class): object
    {
        return $container->get($class);
    }
}

final class SymfonyEngine implements Engine
{
    public function prepare(string $directory): void
    {
        $builder = new ContainerBuilder();

        foreach (graph() as $class => $_) {
            // Services are private unless something asks the container for them.
            $builder->register($class, $class)->setAutowired(true)->setPublic(isAskedFor($class))->setShared(isShared($class));
        }

        $builder->compile();
        file_put_contents($directory . '/symfony.php', new PhpDumper($builder)->dump(['class' => 'SymfonyContainer', 'namespace' => 'Bench\\Dumped']));
    }

    public function load(string $directory): void
    {
        require $directory . '/symfony.php';
    }

    public function boot(): object
    {
        return new Dumped\SymfonyContainer();
    }

    public function get(object $container, string $class): object
    {
        return $container->get($class);
    }

    public function fresh(object $container, string $class): object
    {
        return $container->get($class);
    }
}

final class PhpDiEngine implements Engine
{
    private string $directory = '';

    /** @var array<string, mixed> */
    private array $definitions = [];

    public function __construct(
        private readonly bool $compiled = true,
    ) {}

    public function prepare(string $directory): void
    {
        $this->load($directory);
        $this->boot();
    }

    public function load(string $directory): void
    {
        $this->directory = $directory . '/php-di';

        foreach (graph() as $class => $_) {
            $this->definitions[$class] = \DI\autowire();
        }
    }

    public function boot(): object
    {
        $builder = new \DI\ContainerBuilder();
        $builder->addDefinitions($this->definitions);

        if ($this->compiled) {
            $builder->enableCompilation($this->directory);
        }

        return $builder->build();
    }

    public function get(object $container, string $class): object
    {
        return $container->get($class);
    }

    public function fresh(object $container, string $class): ?object
    {
        return $class === 'Bench\\Fresh' ? $container->make($class) : null;
    }
}

final class LaravelEngine implements Engine
{
    public function prepare(string $directory): void {}

    public function load(string $directory): void {}

    public function boot(): object
    {
        $container = new LaravelContainer();

        foreach (graph() as $class => $_) {
            isShared($class) ? $container->singleton($class) : $container->bind($class);
        }

        return $container;
    }

    public function get(object $container, string $class): object
    {
        return $container->get($class);
    }

    public function fresh(object $container, string $class): object
    {
        return $container->get($class);
    }
}

final class LeagueEngine implements Engine
{
    public function prepare(string $directory): void {}

    public function load(string $directory): void {}

    public function boot(): object
    {
        $container = new LeagueContainer();

        foreach (graph() as $class => $dependencies) {
            $definition = isShared($class) ? $container->addShared($class) : $container->add($class);
            $definition->addArguments($dependencies);
        }

        return $container;
    }

    public function get(object $container, string $class): object
    {
        return $container->get($class);
    }

    public function fresh(object $container, string $class): object
    {
        return $container->get($class);
    }
}

final class NetteEngine implements Engine
{
    private string $class = '';

    public function prepare(string $directory): void
    {
        $this->load($directory);
    }

    public function load(string $directory): void
    {
        $this->class = new ContainerLoader($directory . '/nette', false)->load(static function (Compiler $compiler): void {
            $services = [];

            foreach (graph() as $class => $_) {
                $services[strtolower(substr($class, 6))] = ['create' => $class];
            }

            $compiler->addConfig(['services' => $services]);
        });
    }

    public function boot(): object
    {
        return new $this->class();
    }

    public function get(object $container, string $class): object
    {
        return $container->getByType($class);
    }

    public function fresh(object $container, string $class): ?object
    {
        return $class === 'Bench\\Fresh' ? $container->createService('fresh') : null;
    }
}

final class PimpleEngine implements Engine
{
    public function prepare(string $directory): void {}

    public function load(string $directory): void {}

    public function boot(): object
    {
        $container = new PimpleContainer();

        foreach (graph() as $class => $dependencies) {
            $factory = static function (PimpleContainer $c) use ($class, $dependencies): object {
                $arguments = [];

                foreach ($dependencies as $dependency) {
                    $arguments[] = $c[$dependency];
                }

                return new $class(...$arguments);
            };
            $container[$class] = isShared($class) ? $factory : $container->factory($factory);
        }

        return $container;
    }

    public function get(object $container, string $class): object
    {
        return $container[$class];
    }

    public function fresh(object $container, string $class): object
    {
        return $container[$class];
    }
}

/** @return array<string, array{package: string, engine: Engine, compiled: bool}> */
function engines(): array
{
    return [
        'KaririCode' => ['package' => 'kariricode/dependency-injection', 'engine' => new KaririCodeEngine(), 'compiled' => true],
        'Symfony' => ['package' => 'symfony/dependency-injection', 'engine' => new SymfonyEngine(), 'compiled' => true],
        'PHP-DI' => ['package' => 'php-di/php-di', 'engine' => new PhpDiEngine(), 'compiled' => true],
        'Nette' => ['package' => 'nette/di', 'engine' => new NetteEngine(), 'compiled' => true],
        'KaririCode, not compiled' => ['package' => 'kariricode/dependency-injection', 'engine' => new KaririCodeRuntimeEngine(), 'compiled' => false],
        'PHP-DI, not compiled' => ['package' => 'php-di/php-di', 'engine' => new PhpDiEngine(compiled: false), 'compiled' => false],
        'Laravel' => ['package' => 'illuminate/container', 'engine' => new LaravelEngine(), 'compiled' => false],
        'League' => ['package' => 'league/container', 'engine' => new LeagueEngine(), 'compiled' => false],
        'Pimple' => ['package' => 'pimple/pimple', 'engine' => new PimpleEngine(), 'compiled' => false],
    ];
}
