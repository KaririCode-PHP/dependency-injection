<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

interface LoggerInterface
{
    public function log(string $message): void;
}
