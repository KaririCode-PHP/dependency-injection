<?php

declare(strict_types=1);

namespace Shop\Catalog;

use Shop\Storage\Database;

final readonly class SqlStock implements Stock
{
    public function __construct(
        private Database $database,
    ) {}

    public function available(int $productId): int
    {
        return (int) ($this->database->rows('SELECT quantity FROM stock WHERE product_id = :id', ['id' => $productId])[0]['quantity'] ?? 0);
    }

    public function reserve(int $productId, int $quantity): void
    {
        $this->database->execute('UPDATE stock SET quantity = quantity - :quantity WHERE product_id = :id', ['quantity' => $quantity, 'id' => $productId]);
    }
}
