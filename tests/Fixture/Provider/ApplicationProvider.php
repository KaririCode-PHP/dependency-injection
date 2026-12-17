<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Provider\AbstractServiceProvider;
use KaririCode\DependencyInjection\Tests\Fixture\MailerInterface;
use KaririCode\DependencyInjection\Tests\Fixture\SimpleService;
use KaririCode\DependencyInjection\Tests\Fixture\SmtpMailer;

/** Uses the container's own scoped() when it is this package's Container. */
final class ApplicationProvider extends AbstractServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(MailerInterface::class, SmtpMailer::class);

        if ($container instanceof Container) {
            $container->scoped(SimpleService::class);
        }
    }
}
