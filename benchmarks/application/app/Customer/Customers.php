<?php

declare(strict_types=1);

namespace Shop\Customer;

interface Customers
{
    public function byKey(string $key): ?Customer;
}
