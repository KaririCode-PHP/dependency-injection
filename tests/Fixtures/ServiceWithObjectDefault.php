<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class ServiceWithObjectDefault
{
    public function __construct(
        public SimpleService $service = new SimpleService(),
    ) {}
}
