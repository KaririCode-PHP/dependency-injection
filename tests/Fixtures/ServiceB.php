<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class ServiceB
{
    public function __construct(public ServiceA $a) {}
}
