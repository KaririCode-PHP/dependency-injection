<?php

declare(strict_types=1);

namespace Shop\Log;

use Shop\Time\Clock;

/** Writes to a logger of its own, which is not the one the rest of the application gets. */
final readonly class AuditTrail
{
    public function __construct(
        private Logger $logger,
        private Clock $clock,
    ) {}

    public function record(string $what, int $id): void
    {
        $this->logger->log('audit', $what, ['id' => $id, 'at' => $this->clock->now()->getTimestamp()]);
    }
}
