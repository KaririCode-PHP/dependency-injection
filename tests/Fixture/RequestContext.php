<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

use KaririCode\DependencyInjection\Attribute\Scoped;

#[Scoped('request')]
final readonly class RequestContext
{
    public string $requestId;

    public function __construct()
    {
        $this->requestId = uniqid('req_', true);
    }
}
