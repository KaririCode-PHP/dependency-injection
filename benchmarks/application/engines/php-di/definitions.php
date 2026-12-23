<?php

declare(strict_types=1);

use function DI\autowire;
use function DI\factory;
use function DI\get;

$services = require dirname(__DIR__, 2) . '/build/services.php';
$definitions = [];

/** The package has no lifetime for a new object on each injection, so it is written where it is needed. */
$define = static function (string $class) use ($services): DI\Definition\Helper\AutowireDefinitionHelper {
    $definition = autowire($class);

    foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
        $type = (string) $parameter->getType();

        if (isset($services['new'][$type])) {
            $definition->constructorParameter($parameter->getName(), autowire($services['new'][$type]));
        }
    }

    return $definition;
};

foreach ($services['shared'] + $services['request'] as $id => $class) {
    $definitions[$id] = $define($class);
}

foreach ($services['decorators'] as $id => $class) {
    $definitions["{$id}.inner"] = $definitions[$id];
    $definitions[$id] = autowire($class)->constructorParameter('inner', get("{$id}.inner"));
}

foreach ($services['contextual'] as [$consumer, $parameter, , $id]) {
    $definitions[$consumer]->constructorParameter($parameter, get($id));
}

foreach ($services['factories'] as $id => $factory) {
    $definitions[$id] = factory($factory);

    foreach (new ReflectionMethod(...$factory)->getParameters() as $parameter) {
        $definitions[$id]->parameter($parameter->getName(), get((string) $parameter->getType()));
    }
}

return $definitions;
