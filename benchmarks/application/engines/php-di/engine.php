<?php

declare(strict_types=1);

use Bench\Engine;
use DI\ContainerBuilder;
use Psr\Container\ContainerInterface;

/** The container lives for one request, so what is one for each request is shared. */
return new class implements Engine {
    public function prepare(array $services, string $directory): void
    {
        $this->boot($directory);
    }

    public function boot(string $directory): ContainerInterface
    {
        // The path of the definitions, and not the array: a compiled container does not read them.
        return new ContainerBuilder()
            ->enableCompilation($directory)
            ->addDefinitions(__DIR__ . '/definitions.php')
            ->build();
    }
};
