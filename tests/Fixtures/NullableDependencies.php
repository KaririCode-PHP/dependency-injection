<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class NullableDependencies
{
    public function __construct(
        public ?MailerInterface $mailer,
        public ?string $label,
        public SimpleService $simple,
    ) {}
}
