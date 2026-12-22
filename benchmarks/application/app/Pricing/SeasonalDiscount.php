<?php

declare(strict_types=1);

namespace Shop\Pricing;

use Shop\Customer\Customer;
use Shop\Time\Clock;

final readonly class SeasonalDiscount implements Discount
{
    public function __construct(
        private Clock $clock,
    ) {}

    public function rate(Customer $customer, int $quantity): int
    {
        return $this->clock->now()->format('n') === '12' ? 300 : 0;
    }
}
