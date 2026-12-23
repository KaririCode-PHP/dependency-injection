<?php

declare(strict_types=1);

namespace Shop\Text;

use Shop\Settings;

final readonly class MoneyFormatter
{
    private string $symbol;

    public function __construct(Settings $settings)
    {
        $this->symbol = ['BRL' => 'R$', 'USD' => 'US$'][$settings->currency] ?? $settings->currency;
    }

    public function format(int $cents): string
    {
        return $this->symbol . ' ' . number_format($cents / 100, 2, ',', '.');
    }
}
