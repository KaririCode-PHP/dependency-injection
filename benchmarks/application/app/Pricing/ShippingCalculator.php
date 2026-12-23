<?php

declare(strict_types=1);

namespace Shop\Pricing;

use Shop\Customer\Customer;

final readonly class ShippingCalculator
{
    public function __construct(
        private ShippingRates $rates,
    ) {}

    public function cost(int $grams, Customer $customer): int
    {
        return (int) ceil($grams / 1000) * $this->rates->perKilogram($customer->state);
    }
}
