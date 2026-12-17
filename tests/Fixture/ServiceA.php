<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

final readonly class ServiceA
{
    public function __construct(public ServiceB $b) {}
}
