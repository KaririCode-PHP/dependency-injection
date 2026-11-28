<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class ReadonlyReport
{
    public function __construct(
        public LoggerInterface $logger,
    ) {}
}
