<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

interface MailerInterface
{
    public function send(string $to, string $body): void;
}
