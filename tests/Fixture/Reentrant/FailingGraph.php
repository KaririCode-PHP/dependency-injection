<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

/** Needs a service that changes the container and then fails. */
final class FailingGraph
{
    public function __construct(
        public readonly FailsAfterHook $failing,
    ) {}
}
