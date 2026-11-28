<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DependencyInjection\Provider\DeferredProvider;
use KaririCode\DependencyInjection\Tests\Fixtures\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixtures\SmtpMailer;

final class DeferredMailProvider implements DeferredProvider
{
    public int $registered = 0;
    public int $booted = 0;

    public function register(BindableContainer $container): void
    {
        ++$this->registered;
        $container->bind(MailerInterface::class, SmtpMailer::class);
        $container->bind('mailer.alias', MailerInterface::class);
    }

    public function boot(): void
    {
        ++$this->booted;
    }

    public function provides(): array
    {
        return [MailerInterface::class, 'mailer.alias'];
    }
}
