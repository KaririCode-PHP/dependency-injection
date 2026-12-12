<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Attribute;

/**
 * Selects the service injected into a parameter by identifier, when the
 * parameter type alone does not identify it.
 *
 * Preconditions: the identifier must resolve when the consumer is built;
 * honoured for constructors, decorators, Container::call() and compiled
 * definitions.
 *
 * Thread-safety: immutable attribute value.
 *
 * Side effects: none; read by AutoWiringResolver when it plans a parameter.
 *
 * Example:
 *
 *     public function __construct(#[Inject('mailer.primary')] private MailerInterface $mailer) {}
 *
 * References: Spec V4.3.3 §28.
 *
 * @since 4.0.0
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final readonly class Inject
{
    public function __construct(
        public string $id,
    ) {}
}
