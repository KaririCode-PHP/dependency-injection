<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

final readonly class SuspendingServiceUser
{
    public function __construct(
        public SuspendingService $service,
    ) {}
}
