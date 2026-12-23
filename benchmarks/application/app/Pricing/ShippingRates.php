<?php

declare(strict_types=1);

namespace Shop\Pricing;

interface ShippingRates
{
    public function perKilogram(string $state): int;
}
