<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;

/** A logger whose own constructor runs the hook. */
final class HookedLogger implements LoggerInterface
{
    public function __construct(Container $container, Hook $hook)
    {
        $hook($container);
    }

    #[\Override]
    public function log(string $message): void {}
}
