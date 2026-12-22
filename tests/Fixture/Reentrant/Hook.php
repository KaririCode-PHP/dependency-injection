<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Core\Container;

/** What a constructor does to the container in the middle of a graph. */
final class Hook
{
    /** @param \Closure(Container): mixed $change */
    public function __construct(
        private readonly \Closure $change,
    ) {}

    public function __invoke(Container $container): void
    {
        ($this->change)($container);
    }
}
