<?php

declare(strict_types=1);

namespace Shop\Pricing;

use Shop\Customer\Customer;

interface Discount
{
    /** In hundredths of a percent. */
    public function rate(Customer $customer, int $quantity): int;
}
