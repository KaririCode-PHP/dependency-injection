<?php

declare(strict_types=1);

namespace Shop\Order;

final readonly class Quote
{
    /** @param list<Line> $lines */
    public function __construct(
        public array $lines,
        public int $goods,
        public int $shipping,
        public int $taxes,
    ) {}

    public function total(): int
    {
        return $this->goods + $this->shipping;
    }
}
