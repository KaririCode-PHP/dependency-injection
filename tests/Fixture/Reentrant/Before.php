<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;

/** Built before the hook runs. */
final class Before
{
    public function __construct(
        public readonly LoggerInterface $logger,
    ) {}
}
