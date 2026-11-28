<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class VariadicHandler
{
    /** @var list<LoggerInterface> */
    public array $loggers;

    public function __construct(LoggerInterface ...$loggers)
    {
        $this->loggers = array_values($loggers);
    }
}
