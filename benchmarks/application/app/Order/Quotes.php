<?php

declare(strict_types=1);

namespace Shop\Order;

use Shop\Http\RequestContext;
use Shop\Pricing\ShippingCalculator;
use Shop\Pricing\TaxCalculator;

final readonly class Quotes
{
    public function __construct(
        private Basket $basket,
        private TaxCalculator $taxes,
        private ShippingCalculator $shipping,
        private RequestContext $context,
    ) {}

    /** @param array<int, int> $items Product id => quantity. */
    public function of(array $items, QuoteValidator $validator): Quote
    {
        foreach ($items as $productId => $quantity) {
            $this->basket->add($productId, $quantity) || $validator->reject('quote.product');
        }

        $customer = $this->context->customer();
        $goods = array_sum(array_map(static fn(Line $line): int => $line->cents, $this->basket->lines));
        $grams = array_sum(array_map(static fn(Line $line): int => $line->product->grams * $line->quantity, $this->basket->lines));

        return new Quote($this->basket->lines, $goods, $this->shipping->cost($grams, $customer), $this->taxes->included($goods, $customer));
    }
}
