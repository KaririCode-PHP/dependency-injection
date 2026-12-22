<?php

declare(strict_types=1);

namespace Shop\Event;

use Shop\Event\Listener\CountSales;
use Shop\Event\Listener\ReserveStock;
use Shop\Event\Listener\SendConfirmation;
use Shop\Event\Listener\WriteAudit;
use Shop\Http\Locator;
use Shop\Order\OrderPlaced;

/** Asks for the listeners only when there is an event for them. */
final readonly class EventDispatcher
{
    public const array LISTENERS = [ReserveStock::class, WriteAudit::class, SendConfirmation::class, CountSales::class];

    public function __construct(
        private Locator $locator,
    ) {}

    public function dispatch(OrderPlaced $event): void
    {
        foreach (self::LISTENERS as $listener) {
            $this->locator->get($listener)($event);
        }
    }
}
