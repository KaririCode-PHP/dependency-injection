<?php

declare(strict_types=1);

namespace Shop\Pricing;

use Shop\Customer\Customer;

final readonly class TaxCalculator
{
    public function __construct(
        private TaxTable $table,
    ) {}

    public function included(int $cents, Customer $customer): int
    {
        $rate = $this->table->rate($customer->state);

        return intdiv($cents * $rate, 10_000 + $rate);
    }
}
