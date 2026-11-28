<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Support;

use PHPUnit\Framework\Assert;
use Psr\Container\ContainerInterface;

/** Typed access to services in tests: get() returns mixed by PSR-11. */
final class Resolve
{
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public static function typed(ContainerInterface $container, string $class, ?string $id = null): object
    {
        $service = $container->get($id ?? $class);
        Assert::assertInstanceOf($class, $service);

        return $service;
    }
}
