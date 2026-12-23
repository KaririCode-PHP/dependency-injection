<?php

declare(strict_types=1);

namespace Shop\Log;

interface Logger
{
    /** @param array<string, scalar> $context */
    public function log(string $level, string $message, array $context = []): void;
}
