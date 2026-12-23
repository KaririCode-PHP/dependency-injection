<?php

declare(strict_types=1);

namespace Shop\Pricing;

use Shop\Customer\Customer;

final readonly class PriceRules
{
    /** @var list<Discount> */
    private array $discounts;

    public function __construct(VolumeDiscount $volume, LoyaltyDiscount $loyalty, SeasonalDiscount $seasonal)
    {
        $this->discounts = [$volume, $loyalty, $seasonal];
    }

    public function price(int $cents, Customer $customer, int $quantity = 1): int
    {
        $rate = 0;

        foreach ($this->discounts as $discount) {
            $rate += $discount->rate($customer, $quantity);
        }

        return intdiv($cents * $quantity * (10_000 - $rate), 10_000);
    }
}
