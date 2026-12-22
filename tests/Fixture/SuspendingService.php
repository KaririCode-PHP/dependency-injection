<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

/** Waits for something else in its constructor, as a client that connects would. */
final class SuspendingService
{
    public function __construct()
    {
        \Fiber::getCurrent() instanceof \Fiber && \Fiber::suspend();
    }
}
