<?php

declare(strict_types=1);

namespace Shop\Pricing;

use Shop\Customer\Customer;

final readonly class LoyaltyDiscount implements Discount
{
    public function rate(Customer $customer, int $quantity): int
    {
        return min(500, $customer->orders * 25);
    }
}
