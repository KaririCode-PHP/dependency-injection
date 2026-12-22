<?php

declare(strict_types=1);

namespace Shop\Catalog;

use Shop\Storage\Cache;

/** Decorates the catalog. */
final readonly class CachedCatalog implements Catalog
{
    public function __construct(
        private Catalog $inner,
        private Cache $cache,
    ) {}

    public function find(int $id): ?Product
    {
        return $this->cache->remember("product.{$id}", fn(): ?Product => $this->inner->find($id));
    }

    public function inCategory(string $category): array
    {
        return $this->cache->remember("category.{$category}", fn(): array => $this->inner->inCategory($category));
    }
}
