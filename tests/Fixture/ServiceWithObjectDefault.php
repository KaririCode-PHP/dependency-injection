<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

final readonly class ServiceWithObjectDefault
{
    public function __construct(
        public SimpleService $service = new SimpleService(),
    ) {}
}
