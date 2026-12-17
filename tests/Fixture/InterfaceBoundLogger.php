<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

use KaririCode\DependencyInjection\Attribute\Singleton;

#[Singleton(id: LoggerInterface::class)]
final class InterfaceBoundLogger implements LoggerInterface
{
    public function log(string $message): void {}
}
