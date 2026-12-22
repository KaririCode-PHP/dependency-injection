<?php

declare(strict_types=1);

namespace Shop\Log;

final class MemoryHandler implements Handler
{
    private const int KEPT = 200;

    /** @var list<string> */
    private array $lines = [];

    public function handle(string $line): void
    {
        $this->lines[] = $line;

        if (\count($this->lines) > self::KEPT) {
            array_shift($this->lines);
        }
    }
}
