<?php

declare(strict_types=1);

use Bench\Engine;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\Reference;

/** The container lives for one request, so what is one for each request is shared. */
return new class implements Engine {
    public function prepare(array $services, string $directory): void
    {
        $builder = new ContainerBuilder();
        $builder->setAlias(ContainerInterface::class, 'service_container')->setPublic(true);

        foreach ($services['shared'] + $services['request'] + $services['new'] as $id => $class) {
            $builder->register($id, $class)
                ->setAutowired(true)
                ->setShared(! isset($services['new'][$id]))
                ->setPublic(in_array($id, $services['asked'], true));
        }

        foreach ($services['factories'] as $id => $factory) {
            $builder->register($id, $id)->setAutowired(true)->setFactory($factory);
        }

        foreach ($services['decorators'] as $id => $class) {
            $builder->register($class, $class)->setAutowired(true)->setDecoratedService($id)->setArgument('$inner', new Reference('.inner'));
        }

        foreach ($services['contextual'] as [$consumer, $parameter, , $id]) {
            $builder->getDefinition($consumer)->setArgument('$' . $parameter, new Reference($id));
        }

        $builder->compile();
        file_put_contents($directory . '/compiled.php', new PhpDumper($builder)->dump(['class' => 'Compiled', 'namespace' => 'Bench\\Build']));
    }

    public function boot(string $directory): ContainerInterface
    {
        require_once $directory . '/compiled.php';

        return new Bench\Build\Compiled();
    }
};
