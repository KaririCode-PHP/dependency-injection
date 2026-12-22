<?php

declare(strict_types=1);

namespace Shop\Customer;

use Shop\Storage\Database;

final readonly class SqlCustomers implements Customers
{
    public function __construct(
        private Database $database,
    ) {}

    public function byKey(string $key): ?Customer
    {
        $row = $this->database->rows('SELECT id, name, state, orders FROM customers WHERE api_key = :key', ['key' => $key])[0] ?? null;

        return null === $row ? null : new Customer((int) $row['id'], (string) $row['name'], (string) $row['state'], (int) $row['orders']);
    }
}
