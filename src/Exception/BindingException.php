<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * A registration that the container refuses: the binding cannot be
 * satisfied as declared (codes 3100–3109).
 *
 * Preconditions: raised while bindings are declared — provider register(),
 * bind(), freeze() — never while resolving, so a bad configuration fails at
 * boot instead of on a request.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $container->bind(Clock::class, SystemClock::class);
 *     $container->bind(Clock::class, FrozenClock::class); // 3100, use replace()
 *
 * References: Spec V4.3.3 §8.4 (Configuration family) and §8.5;
 * kariricode/exception ConfigurationException; ADR-009.
 *
 * @since 4.0.0
 *
 * @api
 */
final class BindingException extends ConfigurationFailure implements DependencyInjectionException
{
    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function duplicateBinding(string $id): self
    {
        return new self(DiCode::DuplicateBinding, "Service '{$id}' is already bound. Use replace() to override it explicitly.");
    }

    public static function invalidConcrete(string $id, string $reason): self
    {
        return new self(DiCode::InvalidConcrete, "Invalid concrete for '{$id}': {$reason}.");
    }

    public static function frozenContainer(string $target): self
    {
        return new self(DiCode::FrozenContainer, "Cannot register '{$target}': the container is frozen.");
    }

    public static function interfaceWithoutConcrete(string $id): self
    {
        return new self(DiCode::InterfaceWithoutConcrete, "'{$id}' is not instantiable; bind it to a concrete class, factory or instance.");
    }

    public static function incompleteContextualBinding(): self
    {
        return new self(DiCode::IncompleteContextualBinding, 'Contextual binding requires the full when()->needs()->give() chain.');
    }

    public static function invalidScope(string $id, string $reason): self
    {
        return new self(DiCode::InvalidScope, "Invalid scope for '{$id}': {$reason}.");
    }

    public static function invalidDecorator(string $decorator, string $reason): self
    {
        return new self(DiCode::InvalidDecorator, "Invalid decorator '{$decorator}': {$reason}.");
    }

    public static function notBound(string $id, string $operation): self
    {
        return new self(DiCode::NotBound, "Cannot {$operation} '{$id}': no binding is registered for it.");
    }
}
