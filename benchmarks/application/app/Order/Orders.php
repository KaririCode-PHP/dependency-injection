<?php

declare(strict_types=1);

namespace Shop\Order;

use Shop\Customer\Customer;

interface Orders
{
    public function place(Customer $customer, Quote $quote): int;
}
