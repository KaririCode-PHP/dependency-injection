<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Attribute;

/**
 * Marks a class as one shared instance per container when it is registered
 * through ClassDiscoveryBridge.
 *
 * Preconditions: at most one lifecycle attribute (#[Singleton], #[Scoped],
 * #[Transient]) per class; $id defaults to the class name. A named id
 * ('db.readonly') also makes the class name an alias of it; a type id (an
 * interface) does not.
 *
 * Thread-safety: immutable attribute value.
 *
 * Side effects: none; ClassDiscoveryBridge reads it at boot.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Attribute\Singleton;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
 *
 * interface Mailer {}
 *
 * #[Singleton(id: Mailer::class)]
 * final class SmtpMailer implements Mailer {}
 *
 * $container = new Container();
 * (new ClassDiscoveryBridge($container))->registerFromClassNames([SmtpMailer::class]);
 *
 * assert($container->get(Mailer::class) === $container->get(Mailer::class));
 * ```
 *
 * References: Spec V4.3.3 §28 (attributes as metadata); ADR-003.
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Singleton
{
    public function __construct(
        public ?string $id = null,
    ) {}
}
