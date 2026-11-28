<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Contract\Exception\Configuration;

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
 * References: Spec V4.3.3 §8.4 (Configuration family) and §8.5.
 *
 * @since 4.0.0
 */
final class BindingException extends DependencyInjectionException implements Configuration
{
    public static function duplicateBinding(string $id): self
    {
        return new self("Service '{$id}' is already bound. Use replace() to override it explicitly.", 3100);
    }

    public static function invalidConcrete(string $id, string $reason): self
    {
        return new self("Invalid concrete for '{$id}': {$reason}.", 3101);
    }

    public static function frozenContainer(string $target): self
    {
        return new self("Cannot register '{$target}': the container is frozen.", 3102);
    }

    public static function interfaceWithoutConcrete(string $id): self
    {
        return new self("'{$id}' is not instantiable; bind it to a concrete class, factory or instance.", 3103);
    }

    public static function incompleteContextualBinding(): self
    {
        return new self('Contextual binding requires the full when()->needs()->give() chain.', 3104);
    }

    public static function invalidScope(string $id, string $reason): self
    {
        return new self("Invalid scope for '{$id}': {$reason}.", 3105);
    }

    public static function invalidDecorator(string $decorator, string $reason): self
    {
        return new self("Invalid decorator '{$decorator}': {$reason}.", 3106);
    }

    public static function notBound(string $id, string $operation): self
    {
        return new self("Cannot {$operation} '{$id}': no binding is registered for it.", 3107);
    }
}
