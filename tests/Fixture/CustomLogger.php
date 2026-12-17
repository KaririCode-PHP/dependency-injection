<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

use KaririCode\DependencyInjection\Attribute\Singleton;

#[Singleton(id: 'custom.logger')]
final class CustomLogger implements LoggerInterface
{
    public function log(string $message): void {}
}
