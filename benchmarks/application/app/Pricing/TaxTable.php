<?php

declare(strict_types=1);

namespace Shop\Pricing;

use Shop\Settings;

final readonly class TaxTable
{
    /** @var array<string, int> State => hundredths of a percent. */
    private array $rates;

    public function __construct(Settings $settings)
    {
        $this->rates = $settings->currency === 'BRL' ? ['CE' => 2000, 'SP' => 1800, 'RJ' => 2200, 'PE' => 2050] : [];
    }

    public function rate(string $state): int
    {
        return $this->rates[$state] ?? 1700;
    }
}
