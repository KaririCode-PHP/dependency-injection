<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;

/** A decorator whose own constructor runs the hook. */
final class HookedDecorator implements LoggerInterface
{
    public function __construct(
        public readonly LoggerInterface $inner,
        Container $container,
        Hook $hook,
    ) {
        $hook($container);
    }

    #[\Override]
    public function log(string $message): void {}
}
