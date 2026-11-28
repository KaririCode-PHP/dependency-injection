<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

abstract class AbstractService
{
    abstract public function handle(): string;
}
