<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use Psr\Container\ContainerInterface;

/** Its constructor asks the container that PSR-11 describes. */
final class ReadsContainer
{
    public readonly bool $isKnown;

    public function __construct(ContainerInterface $container)
    {
        $this->isKnown = $container->has(self::class);
    }
}
