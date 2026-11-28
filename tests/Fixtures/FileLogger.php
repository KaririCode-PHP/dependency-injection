<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final class FileLogger implements LoggerInterface
{
    /** @var list<string> */
    public array $logs = [];

    public function log(string $message): void
    {
        $this->logs[] = $message;
    }
}
