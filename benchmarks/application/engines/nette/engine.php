<?php

declare(strict_types=1);

use Bench\Engine;
use Nette\DI\Compiler;
use Nette\DI\ContainerLoader;
use Psr\Container\ContainerInterface;

/** The container lives for one request, so what is one for each request is shared. */
return new class implements Engine {
    public function prepare(array $services, string $directory): void
    {
        $this->boot($directory);
    }

    public function boot(string $directory): ContainerInterface
    {
        $class = new ContainerLoader($directory, false)->load(static function (Compiler $compiler): void {
            $compiler->addConfig(['services' => require __DIR__ . '/services.php']);
        });

        return new $class()->getService('psr');
    }
};
