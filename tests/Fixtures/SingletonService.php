<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

use KaririCode\DependencyInjection\Attribute\Singleton;

#[Singleton]
final readonly class SingletonService
{
    public string $id;

    public function __construct()
    {
        $this->id = uniqid('svc_', true);
    }
}
