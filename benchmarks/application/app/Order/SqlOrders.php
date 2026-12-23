<?php

declare(strict_types=1);

namespace Shop\Order;

use Shop\Customer\Customer;
use Shop\Storage\Database;
use Shop\Time\Clock;

final readonly class SqlOrders implements Orders
{
    public function __construct(
        private Database $database,
        private Clock $clock,
    ) {}

    public function place(Customer $customer, Quote $quote): int
    {
        $this->database->execute(
            'INSERT INTO orders (customer_id, total, placed_at) VALUES (:customer, :total, :at)',
            ['customer' => $customer->id, 'total' => $quote->total(), 'at' => $this->clock->now()->getTimestamp()],
        );
        $order = $this->database->inserted();

        foreach ($quote->lines as $line) {
            $this->database->execute(
                'INSERT INTO order_lines (order_id, product_id, quantity, cents) VALUES (:order, :product, :quantity, :cents)',
                ['order' => $order, 'product' => $line->product->id, 'quantity' => $line->quantity, 'cents' => $line->cents],
            );
        }

        return $order;
    }
}
