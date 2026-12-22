<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;

/** Built after the hook ran. */
final class After
{
    public function __construct(
        public readonly LoggerInterface $logger,
    ) {}
}
