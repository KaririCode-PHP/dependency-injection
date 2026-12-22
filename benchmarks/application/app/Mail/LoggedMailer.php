<?php

declare(strict_types=1);

namespace Shop\Mail;

use Shop\Log\Logger;
use Shop\Settings;

/** Sends nothing: a mail server would hide what is measured. */
final readonly class LoggedMailer implements Mailer
{
    private string $from;

    public function __construct(
        private Logger $logger,
        Settings $settings,
    ) {
        $this->from = $settings->locale === 'pt_BR' ? 'loja@example.com' : 'shop@example.com';
    }

    public function send(string $to, string $subject, string $body): void
    {
        $this->logger->log('info', $subject, ['from' => $this->from, 'to' => $to, 'bytes' => \strlen($body)]);
    }
}
