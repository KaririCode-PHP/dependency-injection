<?php

declare(strict_types=1);

use Nette\DI\Definitions\Reference;
use Nette\DI\Definitions\Statement;

$services = require dirname(__DIR__, 2) . '/build/services.php';
$config = ['psr' => ['create' => new Statement(NetteContainer::class, [new Reference('container')])]];
$name = static fn(string $id): string => strtolower(strtr($id, ['\\' => '_', '.' => '_']));

foreach ($services['shared'] + $services['request'] as $id => $class) {
    $arguments = [];

    // The package shares every service, so a new object on each injection is written where it is needed.
    foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
        if (isset($services['new'][(string) $parameter->getType()])) {
            $arguments[$parameter->getName()] = new Statement($services['new'][(string) $parameter->getType()]);
        }
    }

    $config[$name($id)] = ['create' => new Statement($class, $arguments), 'autowired' => ! str_contains($id, '.')];
}

foreach ($services['decorators'] as $id => $class) {
    $config[$name($id) . '_inner'] = ['autowired' => false] + $config[$name($id)];
    $config[$name($id)] = ['create' => new Statement($class, ['inner' => new Reference($name($id) . '_inner')])];
}

foreach ($services['contextual'] as [$consumer, $parameter, , $id]) {
    $config[$name($consumer)]['create']->arguments[$parameter] = new Reference($name($id));
}

foreach ($services['factories'] as $id => $factory) {
    $config[$name($id)] = ['create' => new Statement($factory)];
}

return $config;
