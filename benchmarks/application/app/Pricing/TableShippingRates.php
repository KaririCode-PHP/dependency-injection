<?php

declare(strict_types=1);

namespace Shop\Pricing;

final readonly class TableShippingRates implements ShippingRates
{
    public function perKilogram(string $state): int
    {
        return ['CE' => 450, 'PE' => 620, 'SP' => 1190, 'RJ' => 1240][$state] ?? 1500;
    }
}
