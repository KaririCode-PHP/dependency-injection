<?php

declare(strict_types=1);

use Nette\DI\Container;
use Psr\Container\ContainerInterface;

/** The package has a container of its own kind; this gives it the interface that the application asks for. */
final readonly class NetteContainer implements ContainerInterface
{
    public function __construct(
        private Container $container,
    ) {}

    public function get(string $id): mixed
    {
        return $this->container->getByType($id);
    }

    public function has(string $id): bool
    {
        return $this->container->getByType($id, false) !== null;
    }
}
