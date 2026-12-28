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
 * Each named constructor states one rule; what a handler reads is typed
 * data: `$serviceId`, `$concrete`, `$decorator`, `$scope`, `$consumer` and
 * `$operation` (Specification 4.8.1 §8.4; ADR-010).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\BindingException;
 * use KaririCode\DependencyInjection\Exception\DiCode;
 *
 * interface Mailer {}
 * final class SmtpMailer implements Mailer {}
 *
 * $container = new Container();
 * $container->bind(Mailer::class, SmtpMailer::class);
 *
 * try {
 *     $container->bind(Mailer::class, SmtpMailer::class);   // use replace() to override
 * } catch (BindingException $refused) {
 *     assert($refused->getCode() === DiCode::DuplicateBinding->value);
 *     assert($refused->serviceId === Mailer::class);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: Specification 4.8.1 §8.4 (Configuration family) and §8.5;
 * kariricode/exception ConfigurationException; ADR-009; ADR-010.
 *
 * @since 4.0.0
 *
 * @api
 */
final class BindingException extends ConfigurationFailure implements DependencyInjectionException
{
    /** The service id the binding concerns. */
    public private(set) ?string $serviceId = null;

    /** The concrete that cannot serve the binding: a class, or a "Class::method" factory. */
    public private(set) ?string $concrete = null;

    /** The decorator class that cannot decorate. */
    public private(set) ?string $decorator = null;

    /** The scope name the binding gave. */
    public private(set) ?string $scope = null;

    /** The operation that needs a binding: tag. */
    public private(set) ?string $operation = null;

    /** The consumer class of a contextual binding. */
    public private(set) ?string $consumer = null;

    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function duplicateBinding(string $id): self
    {
        $duplicate = new self(DiCode::DuplicateBinding, "Service '{$id}' is already bound. Use replace() to override it explicitly.");
        $duplicate->serviceId = $id;

        return $duplicate;
    }

    public static function emptyId(): self
    {
        $invalid = new self(DiCode::InvalidConcrete, "Invalid concrete for '': service id must not be empty.");
        $invalid->serviceId = '';

        return $invalid;
    }

    public static function emptyConcrete(string $id): self
    {
        $invalid = new self(DiCode::InvalidConcrete, "Invalid concrete for '{$id}': concrete must not be an empty string.");
        $invalid->serviceId = $id;

        return $invalid;
    }

    public static function concreteNotInstantiable(string $id, string $concrete): self
    {
        $invalid = new self(DiCode::InvalidConcrete, "Invalid concrete for '{$id}': '{$concrete}' is not instantiable.");
        $invalid->serviceId = $id;
        $invalid->concrete = $concrete;

        return $invalid;
    }

    public static function selfBinding(string $id): self
    {
        $invalid = new self(DiCode::InvalidConcrete, "Invalid concrete for '{$id}': binding resolves to itself; bind a concrete class, factory or instance.");
        $invalid->serviceId = $id;

        return $invalid;
    }

    public static function lazyNeedsClassName(string $id): self
    {
        $invalid = new self(DiCode::InvalidConcrete, "Invalid concrete for '{$id}': lazy bindings require a class name.");
        $invalid->serviceId = $id;

        return $invalid;
    }

    public static function lazyNeedsUserClass(string $id): self
    {
        $invalid = new self(DiCode::InvalidConcrete, "Invalid concrete for '{$id}': lazy bindings require an instantiable user-defined class.");
        $invalid->serviceId = $id;

        return $invalid;
    }

    public static function notAStaticFactory(string $id, string $concrete): self
    {
        $invalid = new self(DiCode::InvalidConcrete, "Invalid concrete for '{$id}': '{$concrete}' is not a callable static method.");
        $invalid->serviceId = $id;
        $invalid->concrete = $concrete;

        return $invalid;
    }

    public static function idNotInstantiable(string $id): self
    {
        $invalid = new self(DiCode::InvalidConcrete, "Invalid concrete for '{$id}': an id without concrete must be an instantiable class.");
        $invalid->serviceId = $id;

        return $invalid;
    }

    public static function overridesNeedAClassBinding(string $id): self
    {
        $invalid = new self(
            DiCode::InvalidConcrete,
            "Invalid concrete for '{$id}': make() needs a class binding; factories and instances take no constructor overrides.",
        );
        $invalid->serviceId = $id;

        return $invalid;
    }

    /** A binding of the service id $target after freeze(). */
    public static function frozenContainer(string $target): self
    {
        $frozen = new self(DiCode::FrozenContainer, "Cannot register '{$target}': the container is frozen.");
        $frozen->serviceId = $target;

        return $frozen;
    }

    public static function contextualBindingAfterFreeze(string $consumer, string $dependency): self
    {
        $frozen = new self(DiCode::FrozenContainer, "Cannot register '{$consumer} → {$dependency}': the container is frozen.");
        $frozen->consumer = $consumer;
        $frozen->serviceId = $dependency;

        return $frozen;
    }

    public static function decoratorAfterFreeze(string $decorator, string $serviceId): self
    {
        $frozen = new self(DiCode::FrozenContainer, "Cannot register 'decorator {$decorator} of {$serviceId}': the container is frozen.");
        $frozen->decorator = $decorator;
        $frozen->serviceId = $serviceId;

        return $frozen;
    }

    public static function interfaceWithoutConcrete(string $id): self
    {
        $invalid = new self(DiCode::InterfaceWithoutConcrete, "'{$id}' is not instantiable; bind it to a concrete class, factory or instance.");
        $invalid->serviceId = $id;

        return $invalid;
    }

    public static function incompleteContextualBinding(): self
    {
        return new self(DiCode::IncompleteContextualBinding, 'Contextual binding requires the full when()->needs()->give() chain.');
    }

    public static function scopeNameMissing(string $id): self
    {
        $invalid = new self(DiCode::InvalidScope, "Invalid scope for '{$id}': scoped bindings require a scope name.");
        $invalid->serviceId = $id;

        return $invalid;
    }

    public static function scopeNameOnUnscoped(string $id, string $scope): self
    {
        $invalid = new self(DiCode::InvalidScope, "Invalid scope for '{$id}': scope name '{$scope}' is only valid for scoped bindings.");
        $invalid->serviceId = $id;
        $invalid->scope = $scope;

        return $invalid;
    }

    public static function decoratorNotFound(string $decorator): self
    {
        $invalid = new self(DiCode::InvalidDecorator, "Invalid decorator '{$decorator}': class does not exist.");
        $invalid->decorator = $decorator;

        return $invalid;
    }

    public static function decoratorNotInstantiable(string $decorator): self
    {
        $invalid = new self(DiCode::InvalidDecorator, "Invalid decorator '{$decorator}': class is not instantiable.");
        $invalid->decorator = $decorator;

        return $invalid;
    }

    public static function decoratorWithoutInner(string $decorator): self
    {
        $invalid = new self(DiCode::InvalidDecorator, "Invalid decorator '{$decorator}': the first constructor parameter must receive the decorated instance.");
        $invalid->decorator = $decorator;

        return $invalid;
    }

    /** One batch of attributed classes that lists the decorator class again. */
    public static function decoratorListedTwice(string $decorator, string $serviceId): self
    {
        $invalid = new self(DiCode::InvalidDecorator, "Invalid decorator '{$decorator}': the batch lists it twice, which would wrap '{$serviceId}' in it twice.");
        $invalid->decorator = $decorator;
        $invalid->serviceId = $serviceId;

        return $invalid;
    }

    public static function tagWithoutBinding(string $id): self
    {
        $missing = new self(DiCode::NotBound, "Cannot tag '{$id}': no binding is registered for it.");
        $missing->serviceId = $id;
        $missing->operation = 'tag';

        return $missing;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the operation, such as tagWithoutBinding() (Specification 4.8.1 §8.4; ADR-010).
     */
    public static function notBound(string $id, string $operation): self
    {
        $missing = new self(DiCode::NotBound, "Cannot {$operation} '{$id}': no binding is registered for it.");
        $missing->serviceId = $id;
        $missing->operation = $operation;

        return $missing;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, such as emptyConcrete() (Specification 4.8.1 §8.4; ADR-010).
     */
    public static function invalidConcrete(string $id, string $reason): self
    {
        $invalid = new self(DiCode::InvalidConcrete, "Invalid concrete for '{$id}': {$reason}.");
        $invalid->serviceId = $id;

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use scopeNameMissing() or scopeNameOnUnscoped() (Specification 4.8.1 §8.4; ADR-010).
     */
    public static function invalidScope(string $id, string $reason): self
    {
        $invalid = new self(DiCode::InvalidScope, "Invalid scope for '{$id}': {$reason}.");
        $invalid->serviceId = $id;

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use decoratorNotFound(), decoratorNotInstantiable() or decoratorWithoutInner() (Specification 4.8.1 §8.4; ADR-010).
     */
    public static function invalidDecorator(string $decorator, string $reason): self
    {
        $invalid = new self(DiCode::InvalidDecorator, "Invalid decorator '{$decorator}': {$reason}.");
        $invalid->decorator = $decorator;

        return $invalid;
    }
}
