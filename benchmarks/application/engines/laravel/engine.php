<?php

declare(strict_types=1);

use Bench\Engine;
use Illuminate\Container\Container;
use Psr\Container\ContainerInterface;
use Shop\Settings;
use Shop\Storage\Connection;

/** The package does not compile, so each request registers the services. */
return new class implements Engine {
    public function prepare(array $services, string $directory): void {}

    public function boot(string $directory): ContainerInterface
    {
        $services = require dirname(__DIR__, 2) . '/build/services.php';
        $container = new Container();
        $container->instance(ContainerInterface::class, $container);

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
            $container->extend($id, static fn(object $inner, Container $c): object => $c->make($class, ['inner' => $inner]));
        }

        foreach ($services['contextual'] as [$consumer, , $type, $id]) {
            $container->when($consumer)->needs($type)->give($id);
        }

        $container->singleton(Settings::class, static fn(): Settings => Settings::fromEnvironment());
        $container->singleton(PDO::class, static fn(Container $c): PDO => Connection::open($c->make(Settings::class)));

        return $container;
    }
};
