<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class ServiceA
{
    public function __construct(public ServiceB $b) {}
}
