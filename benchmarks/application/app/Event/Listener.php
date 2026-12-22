<?php

declare(strict_types=1);

namespace Shop\Event;

use Shop\Order\OrderPlaced;

interface Listener
{
    public function __invoke(OrderPlaced $event): void;
}
