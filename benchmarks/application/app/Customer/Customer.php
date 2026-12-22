<?php

declare(strict_types=1);

namespace Shop\Customer;

final readonly class Customer
{
    public function __construct(
        public int $id,
        public string $name,
        public string $state,
        public int $orders,
    ) {}
}
