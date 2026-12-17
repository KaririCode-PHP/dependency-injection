<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

interface MailerInterface
{
    public function send(string $to, string $body): void;
}
