<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Provider;

use KaririCode\Contract\DI\ServiceProvider;

/**
 * A service provider loaded on first use: register() and boot() run the
 * first time one of the identifiers in provides() is requested.
 *
 * Extension of kariricode/contract's ServiceProvider that only this
 * container understands; other containers treat it as an eager provider.
 *
 * Preconditions: provides() lists every identifier that register() binds
 * and returns the same list on every call; an empty list makes the
 * provider eager.
 *
 * Thread-safety: called during boot or on the first request for a listed
 * identifier; providers must not keep per-request state.
 *
 * Side effects: none in provides().
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Provider\DeferredProvider;
 *
 * interface Mailer {}
 * final class SmtpMailer implements Mailer {}
 *
 * final class MailProvider implements DeferredProvider
 * {
 *     public int $registrations = 0;
 *     public function provides(): array { return [Mailer::class]; }
 *     public function register(BindableContainer $container): void
 *     {
 *         $this->registrations++;
 *         $container->bind(Mailer::class, SmtpMailer::class, singleton: true);
 *     }
 *     public function boot(): void {}
 * }
 *
 * $provider = new MailProvider();
 * $container = new Container();
 * $container->addProvider($provider);
 *
 * assert($provider->registrations === 0);
 * $container->get(Mailer::class);
 * assert($provider->registrations === 1);
 * ```
 *
 * References: kariricode/contract 2.11 DI\ServiceProvider; Laravel,
 * "Deferred Providers".
 *
 * @see https://laravel.com/docs/providers#deferred-providers
 *
 * @since 4.0.0
 *
 * @api
 */
interface DeferredProvider extends ServiceProvider
{
    /** @return list<string> */
    public function provides(): array;
}
