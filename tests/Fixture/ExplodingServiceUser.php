<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

final readonly class ExplodingServiceUser
{
    public function __construct(
        public ExplodingService $service,
    ) {}
}
