<?php

declare(strict_types=1);

namespace Shop\Catalog;

final readonly class ProductHydrator
{
    /** @param array<string, scalar|null> $row */
    public function hydrate(array $row): Product
    {
        return new Product((int) $row['id'], (string) $row['name'], (string) $row['category'], (int) $row['cents'], (int) $row['grams']);
    }
}
