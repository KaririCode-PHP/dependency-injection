<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Reentrant;

use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;

/** Nothing asks for the mailer before the hook runs. */
final class MailedGraph
{
    public function __construct(
        public readonly Hooked $hooked,
        public readonly MailerInterface $mailer,
    ) {}
}
