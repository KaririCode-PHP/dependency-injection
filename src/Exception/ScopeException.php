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
 * The scope is typed data, `$scope` (Specification 4.8.1 §8.4; ADR-010).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\DiCode;
 * use KaririCode\DependencyInjection\Exception\ScopeException;
 *
 * $container = new Container();
 * $container->beginScope('request');
 *
 * try {
 *     $container->beginScope('request');
 * } catch (ScopeException $refused) {
 *     assert($refused->getCode() === DiCode::ScopeAlreadyActive->value);
 *     assert($refused->scope === 'request');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: Specification 4.8.1 §8.4 (ContainerFailure family) and §12;
 * kariricode/exception ContainerException; ADR-009; ADR-010.
 *
 * @since 4.0.0
 *
 * @api
 */
final class ScopeException extends ContainerFailure implements DependencyInjectionException
{
    /** The scope that is not, or is already, active. */
    public private(set) ?string $scope = null;

    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function notActive(string $scope): self
    {
        $inactive = new self(DiCode::ScopeNotActive, "Scope '{$scope}' is not active. Call beginScope('{$scope}') first.");
        $inactive->scope = $scope;

        return $inactive;
    }

    public static function alreadyActive(string $scope): self
    {
        $active = new self(DiCode::ScopeAlreadyActive, "Scope '{$scope}' is already active.");
        $active->scope = $scope;

        return $active;
    }
}
