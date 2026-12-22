<?php

declare(strict_types=1);

namespace Shop\Event\Listener;

use Shop\Catalog\Stock;
use Shop\Event\Listener;
use Shop\Order\OrderPlaced;

final readonly class ReserveStock implements Listener
{
    public function __construct(
        private Stock $stock,
    ) {}

    public function __invoke(OrderPlaced $event): void
    {
        foreach ($event->quote->lines as $line) {
            $this->stock->reserve($line->product->id, $line->quantity);
        }
    }
}
