<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class SmtpMailer implements MailerInterface
{
    public function __construct(
        public LoggerInterface $logger,
        public CacheInterface $cache,
    ) {}

    public function send(string $to, string $body): void {}
}
