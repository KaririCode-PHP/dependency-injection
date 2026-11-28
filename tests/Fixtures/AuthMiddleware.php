<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\DependencyInjection\Attribute\Tagged;

#[Singleton]
#[Tagged('middleware')]
final class AuthMiddleware
{
    public function handle(): string
    {
        return 'auth';
    }
}
