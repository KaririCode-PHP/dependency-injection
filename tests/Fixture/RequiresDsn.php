<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

final readonly class RequiresDsn
{
    public function __construct(
        public string $dsn,
    ) {}
}
