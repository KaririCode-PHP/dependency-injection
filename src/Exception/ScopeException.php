<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ContainerException as ContainerFailure;

/**
 * A scoped service was requested, or a scope changed, against the scope
 * lifecycle (codes 3120–3129).
 *
 * Preconditions: scopes are begun and ended by the runtime around a unit of
 * work; ScopeRegistry::isActive() is the non-throwing query.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $container->beginScope('request'); // a second call throws 3121
 *
 * References: Spec V4.3.3 §8.4 (ContainerFailure family) and §12;
 * kariricode/exception ContainerException; ADR-009.
 *
 * @since 4.0.0
 *
 * @api
 */
final class ScopeException extends ContainerFailure implements DependencyInjectionException
{
    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function notActive(string $scope): self
    {
        return new self(DiCode::ScopeNotActive, "Scope '{$scope}' is not active. Call beginScope('{$scope}') first.");
    }

    public static function alreadyActive(string $scope): self
    {
        return new self(DiCode::ScopeAlreadyActive, "Scope '{$scope}' is already active.");
    }
}
