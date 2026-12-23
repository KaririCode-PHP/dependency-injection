<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

/** Needs nothing, and reaches the container in a way that no parameter tells. */
final class Alone
{
    /** @var (\Closure(): mixed)|null */
    public static ?\Closure $whenBuilt = null;

    public function __construct()
    {
        null === self::$whenBuilt || (self::$whenBuilt)();
    }
}
