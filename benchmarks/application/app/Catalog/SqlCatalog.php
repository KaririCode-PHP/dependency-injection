<?php

declare(strict_types=1);

namespace Shop\Catalog;

use Shop\Storage\Database;

final readonly class SqlCatalog implements Catalog
{
    public function __construct(
        private Database $database,
        private ProductHydrator $hydrator,
    ) {}

    public function find(int $id): ?Product
    {
        $row = $this->database->rows('SELECT * FROM products WHERE id = :id', ['id' => $id])[0] ?? null;

        return null === $row ? null : $this->hydrator->hydrate($row);
    }

    public function inCategory(string $category): array
    {
        return array_map($this->hydrator->hydrate(...), $this->database->rows('SELECT * FROM products WHERE category = :category ORDER BY name LIMIT 20', ['category' => $category]));
    }
}
