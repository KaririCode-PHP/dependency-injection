<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Core\Container;

/** Runs the hook while the graph that needs it is under construction. */
final class Hooked
{
    public function __construct(Container $container, Hook $hook)
    {
        $hook($container);
    }
}
