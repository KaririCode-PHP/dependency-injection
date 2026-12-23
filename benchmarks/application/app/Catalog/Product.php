<?php

declare(strict_types=1);

namespace Shop\Catalog;

final readonly class Product
{
    public function __construct(
        public int $id,
        public string $name,
        public string $category,
        public int $cents,
        public int $grams,
    ) {}
}
