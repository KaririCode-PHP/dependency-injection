<?php

declare(strict_types=1);

namespace Shop\Http;

use Psr\Container\ContainerInterface;

/** The services that are chosen while a request is served. It adds up the time the container took to give them. */
final class Locator
{
    public private(set) int $nanoseconds = 0;

    public function __construct(
        private readonly ContainerInterface $container,
    ) {}

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    public function get(string $id): object
    {
        $start = hrtime(true);
        $service = $this->container->get($id);
        $this->nanoseconds += hrtime(true) - $start;

        return $service;
    }
}
