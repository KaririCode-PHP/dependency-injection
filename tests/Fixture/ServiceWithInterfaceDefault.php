<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

final readonly class ServiceWithInterfaceDefault
{
    public function __construct(
        public LoggerInterface $logger = new FileLogger(),
    ) {}
}
