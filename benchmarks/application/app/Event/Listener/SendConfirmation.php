<?php

declare(strict_types=1);

namespace Shop\Event\Listener;

use Shop\Event\Listener;
use Shop\Mail\Mailer;
use Shop\Order\OrderPlaced;
use Shop\Text\MoneyFormatter;
use Shop\Text\Translator;

final readonly class SendConfirmation implements Listener
{
    public function __construct(
        private Mailer $mailer,
        private MoneyFormatter $money,
        private Translator $translator,
    ) {}

    public function __invoke(OrderPlaced $event): void
    {
        $this->mailer->send($event->customer->name, $this->translator->translate('order.thanks'), $this->money->format($event->quote->total()));
    }
}
