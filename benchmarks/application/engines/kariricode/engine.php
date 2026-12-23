<?php

declare(strict_types=1);

use Bench\Engine;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use Psr\Container\ContainerInterface;
use Shop\Settings;
use Shop\Storage\Connection;

return new class implements Engine {
    public function prepare(array $services, string $directory): void
    {
        $container = new Container();

        foreach ($services['shared'] as $id => $class) {
            $container->singleton($id, $class);
        }

        foreach ($services['request'] as $id => $class) {
            $container->scoped($id, $class);
        }

        foreach ($services['new'] as $id => $class) {
            $container->bind($id, $class);
        }

        foreach ($services['decorators'] as $id => $class) {
            $container->decorate($id, $class);
        }

        foreach ($services['contextual'] as [$consumer, , $type, $id]) {
            $container->when($consumer)->needs($type)->give($id);
        }

        new ContainerCompiler()->compile($this->factories($container)->freeze(), $directory . '/compiled.php', 'Compiled', 'Bench\\Build');
    }

    public function boot(string $directory): ContainerInterface
    {
        require_once $directory . '/compiled.php';
        $container = $this->factories(Container::fromCompiled(new Bench\Build\Compiled()));
        $container->beginScope('request');

        return $container;
    }

    /** Closures are not compiled, so each request gives them again. */
    private function factories(Container $container): Container
    {
        $container->singleton(Settings::class, static fn(): Settings => Settings::fromEnvironment());
        $container->singleton(PDO::class, static fn(ContainerInterface $c): PDO => Connection::open($c->get(Settings::class)));

        return $container;
    }
};
