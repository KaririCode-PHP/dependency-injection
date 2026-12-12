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
 *     final class ClockProvider extends AbstractServiceProvider
 *     {
 *         public function register(BindableContainer $container): void { $container->bind(Clock::class, SystemClock::class, singleton: true); }
 *     }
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
