<?php

declare(strict_types=1);

namespace Shop\Event\Listener;

use Shop\Event\Listener;
use Shop\Log\AuditTrail;
use Shop\Order\OrderPlaced;

final readonly class WriteAudit implements Listener
{
    public function __construct(
        private AuditTrail $trail,
    ) {}

    public function __invoke(OrderPlaced $event): void
    {
        $this->trail->record('order.placed', $event->order);
    }
}
