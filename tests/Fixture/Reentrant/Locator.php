<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Core\Container;

/** Keeps the container for whoever has this. */
final class Locator
{
    public function __construct(
        public readonly Container $container,
    ) {}
}
