<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class AuditLogger implements LoggerInterface
{
    public function __construct(
        public LoggerInterface $inner,
        public CacheInterface $cache,
    ) {}

    public function log(string $message): void
    {
        $this->inner->log('[audit] ' . $message);
    }
}
