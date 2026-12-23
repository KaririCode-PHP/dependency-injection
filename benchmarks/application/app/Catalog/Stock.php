<?php

declare(strict_types=1);

namespace Shop\Catalog;

interface Stock
{
    public function available(int $productId): int;

    public function reserve(int $productId, int $quantity): void;
}
