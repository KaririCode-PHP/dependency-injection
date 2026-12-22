<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Core\Container;

/** Changes the container and then fails. */
final class FailsAfterHook
{
    public function __construct(Container $container, Hook $hook)
    {
        $hook($container);

        throw new \DomainException('after the hook');
    }
}
