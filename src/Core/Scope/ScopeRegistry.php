<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Scope;

use KaririCode\DependencyInjection\Exception\ScopeException;

/**
 * Named scopes and the instances cached in each one.
 *
 * Scopes are flat and independent: ending 'request' releases only what was
 * cached under 'request'.
 *
 * Preconditions: begin() before resolving scoped services; begin() of an
 * active scope throws 3121 and access to an inactive one 3120; isActive() is
 * the non-throwing query and find() returns null for an absent instance.
 *
 * Thread-safety: not coroutine-aware; long-running runtimes begin and end a
 * scope per unit of work and never interleave two units that share a scope
 * name on one container.
 *
 * Side effects: begin(), end(), remember(), forget() and clear() change the
 * cached instances.
 *
 * Example:
 *
 *     $scopes->begin('request');
 *     $context = $scopes->remember('request', RequestContext::class, fn() => new RequestContext());
 *     $scopes->end('request');
 *
 * References: Spec V4.3.3 §12 (concurrency and state safety).
 *
 * @since 4.0.0
 *
 * @api
 */
final class ScopeRegistry
{
    /** @var array<string, array<string, mixed>> scope → (id → instance) */
    private array $instances = [];

    // ── Lifecycle ────────────────────────────────────────────────────────

    public function begin(string $scope): void
    {
        if (isset($this->instances[$scope])) {
            throw ScopeException::alreadyActive($scope);
        }

        $this->instances[$scope] = [];
    }

    public function end(string $scope): void
    {
        if (! isset($this->instances[$scope])) {
            throw ScopeException::notActive($scope);
        }

        unset($this->instances[$scope]);
    }

    public function isActive(string $scope): bool
    {
        return isset($this->instances[$scope]);
    }

    /** @return list<string> */
    public function activeScopes(): array
    {
        return array_keys($this->instances);
    }

    public function clear(): void
    {
        $this->instances = [];
    }

    // ── Instance cache ───────────────────────────────────────────────────

    /**
     * Get-or-create: $factory runs at most once per id while $scope is active.
     *
     * @param \Closure(): mixed $factory
     */
    public function remember(string $scope, string $id, \Closure $factory): mixed
    {
        if (! isset($this->instances[$scope])) {
            throw ScopeException::notActive($scope);
        }

        if (\array_key_exists($id, $this->instances[$scope])) {
            return $this->instances[$scope][$id];
        }

        $instance = $factory();

        if (isset($this->instances[$scope])) {
            $this->instances[$scope][$id] = $instance;
        }

        return $instance;
    }

    /** Drops $id from every active scope (used when a binding is replaced). */
    public function forget(string $id): void
    {
        foreach ($this->instances as $scope => $instances) {
            unset($this->instances[$scope][$id]);
        }
    }

    public function has(string $scope, string $id): bool
    {
        return isset($this->instances[$scope]) && \array_key_exists($id, $this->instances[$scope]);
    }

    public function find(string $scope, string $id): mixed
    {
        if (! isset($this->instances[$scope])) {
            throw ScopeException::notActive($scope);
        }

        return $this->instances[$scope][$id] ?? null;
    }
}
