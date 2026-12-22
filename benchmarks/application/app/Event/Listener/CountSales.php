<?php

declare(strict_types=1);

namespace Shop\Event\Listener;

use Shop\Event\Listener;
use Shop\Order\OrderPlaced;
use Shop\Storage\Cache;

final readonly class CountSales implements Listener
{
    public function __construct(
        private Cache $cache,
    ) {}

    public function __invoke(OrderPlaced $event): void
    {
        $this->cache->remember("sales.{$event->order}", static fn(): int => $event->quote->total());
    }
}
