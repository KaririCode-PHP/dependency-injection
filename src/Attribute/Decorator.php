<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Attribute;

/**
 * Registers the class as a decorator of another service when it is
 * discovered through ClassDiscoveryBridge.
 *
 * Preconditions: the first constructor parameter receives the decorated
 * instance; the remaining parameters are auto-wired. Chains apply in ascending
 * priority, so the highest priority ends up outermost.
 *
 * Thread-safety: immutable attribute value.
 *
 * Side effects: none; ClassDiscoveryBridge reads it at boot.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Attribute\Decorator;
 * use KaririCode\DependencyInjection\Attribute\Singleton;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
 *
 * interface Mailer { public function send(string $to): string; }
 *
 * #[Singleton(id: Mailer::class)]
 * final class SmtpMailer implements Mailer
 * {
 *     public function send(string $to): string { return "sent to {$to}"; }
 * }
 *
 * #[Decorator(Mailer::class, priority: 10)]
 * final class AuditedMailer implements Mailer
 * {
 *     public function __construct(private Mailer $inner) {}
 *     public function send(string $to): string { return 'audited: ' . $this->inner->send($to); }
 * }
 *
 * $container = new Container();
 * (new ClassDiscoveryBridge($container))->registerFromClassNames([
 *     SmtpMailer::class,
 *     AuditedMailer::class,
 * ]);
 *
 * $receipt = $container->get(Mailer::class)->send('ana@example.com');
 *
 * assert($receipt === 'audited: sent to ana@example.com');
 * ```
 *
 * References: Gamma et al., Design Patterns (1994), Decorator.
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Decorator
{
    public function __construct(
        public string $decorates,
        public int $priority = 0,
    ) {}
}
