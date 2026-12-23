<?php

declare(strict_types=1);

namespace Shop\Pricing;

use Shop\Customer\Customer;

final readonly class VolumeDiscount implements Discount
{
    public function rate(Customer $customer, int $quantity): int
    {
        return match (true) {
            $quantity >= 10 => 800,
            $quantity >= 5 => 400,
            default => 0,
        };
    }
}
