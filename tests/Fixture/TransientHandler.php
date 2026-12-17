<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

use KaririCode\DependencyInjection\Attribute\Transient;

#[Transient]
final readonly class TransientHandler
{
    public string $id;

    public function __construct()
    {
        $this->id = uniqid('hdl_', true);
    }
}
