<?php

declare(strict_types=1);

namespace Shop\Log;

use Shop\Time\Clock;

final readonly class LineLogger implements Logger
{
    public function __construct(
        private Handler $handler,
        private Clock $clock,
    ) {}

    public function log(string $level, string $message, array $context = []): void
    {
        $this->handler->handle($this->clock->now()->format('c') . " {$level} {$message} " . json_encode($context, JSON_THROW_ON_ERROR));
    }
}
