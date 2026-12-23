<?php

declare(strict_types=1);

namespace Shop\Catalog;

interface Catalog
{
    public function find(int $id): ?Product;

    /** @return list<Product> */
    public function inCategory(string $category): array;
}
