<?php

declare(strict_types=1);

namespace Shop\Order;

use Shop\Catalog\Catalog;
use Shop\Http\RequestContext;
use Shop\Pricing\PriceRules;

/** The lines of the request being served: one for each request. */
final class Basket
{
    /** @var list<Line> */
    public private(set) array $lines = [];

    public function __construct(
        private readonly Catalog $catalog,
        private readonly PriceRules $rules,
        private readonly RequestContext $context,
    ) {}

    public function add(int $productId, int $quantity): bool
    {
        $product = $this->catalog->find($productId);

        if (null === $product) {
            return false;
        }

        $this->lines[] = new Line($product, $quantity, $this->rules->price($product->cents, $this->context->customer(), $quantity));

        return true;
    }
}
