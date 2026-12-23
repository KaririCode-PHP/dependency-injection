<?php

declare(strict_types=1);

namespace Bench;

use Psr\Container\ContainerInterface;

/**
 * One container package, set up as its documentation recommends for
 * production. Each engine gets the same table of services.
 *
 * @phpstan-type Services array{
 *     shared: array<string, class-string>,
 *     request: array<string, class-string>,
 *     new: array<string, class-string>,
 *     factories: array<class-string, array{class-string, string}>,
 *     decorators: array<class-string, class-string>,
 *     contextual: list<array{class-string, string, class-string, string}>,
 *     asked: list<string>,
 * }
 */
interface Engine
{
    /**
     * Runs once, as a deployment does. It is not measured.
     *
     * @param Services $services
     */
    public function prepare(array $services, string $directory): void;

    /** Runs in each request: what a front controller writes to have its container. */
    public function boot(string $directory): ContainerInterface;
}
