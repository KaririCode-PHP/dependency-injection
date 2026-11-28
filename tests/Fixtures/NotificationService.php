<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

use KaririCode\DependencyInjection\Attribute\Inject;

final readonly class NotificationService
{
    public function __construct(
        #[Inject('mailer.primary')]
        public MailerInterface $mailer,
        public ?CacheInterface $cache = null,
    ) {}
}
