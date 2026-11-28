<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Contract\Exception\ContainerFailure;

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
 * References: Spec V4.3.3 §8.4 (ContainerFailure family) and §12.
 *
 * @since 4.0.0
 */
final class ScopeException extends DependencyInjectionException implements ContainerFailure
{
    public static function notActive(string $scope): self
    {
        return new self("Scope '{$scope}' is not active. Call beginScope('{$scope}') first.", 3120);
    }

    public static function alreadyActive(string $scope): self
    {
        return new self("Scope '{$scope}' is already active.", 3121);
    }
}
