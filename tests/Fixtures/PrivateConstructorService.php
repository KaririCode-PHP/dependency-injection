<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final class PrivateConstructorService
{
    private function __construct() {}

    public static function create(): self
    {
        return new self();
    }
}
