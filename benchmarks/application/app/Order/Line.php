<?php

declare(strict_types=1);

namespace Shop\Order;

use Shop\Catalog\Product;

final readonly class Line
{
    public function __construct(
        public Product $product,
        public int $quantity,
        public int $cents,
    ) {}
}
