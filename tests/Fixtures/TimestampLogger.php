<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

use KaririCode\DependencyInjection\Attribute\Decorator;

#[Decorator(LoggerInterface::class, priority: 20)]
final readonly class TimestampLogger implements LoggerInterface
{
    public function __construct(
        public LoggerInterface $inner,
    ) {}

    public function log(string $message): void
    {
        $this->inner->log('[' . date('H:i:s') . '] ' . $message);
    }
}
