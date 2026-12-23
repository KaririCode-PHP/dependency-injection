<?php

declare(strict_types=1);

use Bench\Engine;
use Psr\Container\ContainerInterface;

return new class implements Engine {
    public function prepare(array $services, string $directory): void {}

    public function boot(string $directory): ContainerInterface
    {
        return new ByHand();
    }
};
