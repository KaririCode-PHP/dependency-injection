<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;

/** The mailer known when compiling, before a deferred provider brings another. */
final class FirstMailer implements MailerInterface
{
    #[\Override]
    public function send(string $to, string $body): void {}
}
