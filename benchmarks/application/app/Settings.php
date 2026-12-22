<?php

declare(strict_types=1);

namespace Shop;

final readonly class Settings
{
    public function __construct(
        public string $database,
        public string $currency = 'BRL',
        public string $locale = 'pt_BR',
        public int $cacheSeconds = 60,
        public int $requestsPerMinute = 1_000_000,
    ) {}

    public static function fromEnvironment(): self
    {
        return new self(database: (string) getenv('SHOP_DATABASE'));
    }
}
