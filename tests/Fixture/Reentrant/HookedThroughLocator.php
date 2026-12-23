<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

/** Its constructor reaches the container without taking it, which the compiler does not see. */
final class HookedThroughLocator extends Hooked
{
    public function __construct(Locator $locator, Hook $hook)
    {
        $hook($locator->container);
    }
}
