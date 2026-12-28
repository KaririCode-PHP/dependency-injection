<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Provider;

use KaririCode\Contract\DI\ServiceProvider;

/**
 * Base for providers that only bind: boot() does nothing.
 *
 * Preconditions: register() binds and never resolves, because other
 * providers may not have registered yet (kariricode/contract 2.11).
 *
 * Thread-safety: called once per application boot.
 *
 * Side effects: none here; register() of the subclass writes bindings.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Provider\AbstractServiceProvider;
 *
 * interface Mailer {}
 * final class SmtpMailer implements Mailer {}
 *
 * final class MailProvider extends AbstractServiceProvider
 * {
 *     public function register(BindableContainer $container): void
 *     {
 *         $container->bind(Mailer::class, SmtpMailer::class, singleton: true);
 *     }
 * }
 *
 * $container = new Container();
 * $container->addProvider(new MailProvider());
 *
 * assert($container->get(Mailer::class) instanceof SmtpMailer);
 * ```
 *
 * References: Spec V4.3.3 §31 (Provider/ directory of every component).
 *
 * @since 4.0.0
 *
 * @api
 */
abstract class AbstractServiceProvider implements ServiceProvider
{
    #[\Override]
    public function boot(): void {}
}
