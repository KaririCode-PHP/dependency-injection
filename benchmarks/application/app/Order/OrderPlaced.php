<?php

declare(strict_types=1);

namespace Shop\Order;

use Shop\Customer\Customer;

final readonly class OrderPlaced
{
    public function __construct(
        public int $order,
        public Customer $customer,
        public Quote $quote,
    ) {}
}
