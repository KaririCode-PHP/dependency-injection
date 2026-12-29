<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Scope;

use KaririCode\DependencyInjection\Exception\ScopeException;

/**
 * Named scopes and the instances cached in each one.
 *
 * Scopes are flat and independent: ending 'request' releases only what was
 * cached under 'request'. A scope belongs to the Fiber that began it, so two
 * requests served at once each have their own 'request'; one begun outside
 * any Fiber is seen by all of them (ADR-013).
 *
 * Preconditions: begin() before resolving scoped services; begin() of a
 * scope that the same Fiber already began throws 3121 and access to an
 * inactive one 3120; isActive() is the non-throwing query and find() returns
 * null for an absent instance.
 *
 * Thread-safety: Fibers may interleave. What a Fiber began is released when
 * it ends the scope or is destroyed. A Swoole coroutine is not a Fiber:
 * there, one container serves one request at a time.
 *
 * Side effects: begin(), end(), remember(), forget() and clear() change the
 * cached instances.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Scope\ScopeRegistry;
 *
 * $scopes = new ScopeRegistry();
 * $scopes->begin('request');
 *
 * $cart = $scopes->remember('request', 'cart', static fn (): object => new stdClass());
 *
 * assert($scopes->find('request', 'cart') === $cart);
 * $scopes->end('request');
 * assert(!$scopes->isActive('request'));
 * ```
 *
 * References: Spec V4.3.3 §12 (concurrency and state safety); ADR-013.
 *
 * @since 4.0.0
 *
 * @api
 */
final class ScopeRegistry
{
    /** @var array<string, array<string, mixed>> scope → (id → instance), begun outside any Fiber */
    private array $instances = [];

    /** @var array<string, int> id → times it was forgotten, so that the one being built meanwhile is not kept */
    private array $forgotten = [];

    /** @var \WeakMap<object, self>|null The scopes that each Fiber began. */
    private ?\WeakMap $fibers = null;

    /** Whether this registry has ever held a scope; an earlier factory may still be running. */
    private bool $opened = false;

    // ── Lifecycle ────────────────────────────────────────────────────────

    public function begin(string $scope): void
    {
        $fiber = \Fiber::getCurrent();

        if (! $fiber instanceof \Fiber) {
            $this->open($scope);

            return;
        }

        $own = $this->ofThisFiber() ?? new self();
        $own->open($scope);

        /** @var \WeakMap<object, self> $fibers Psalm does not infer the types of an empty map (E-077) */
        $fibers = $this->fibers ?? new \WeakMap();
        $fibers[$fiber] = $own;
        $this->fibers = $fibers;
    }

    public function end(string $scope): void
    {
        $owner = $this->ownerOf($scope);

        if (! isset($owner->instances[$scope])) {
            throw ScopeException::notActive($scope);
        }

        unset($owner->instances[$scope]);
    }

    public function isActive(string $scope): bool
    {
        return isset($this->ownerOf($scope)->instances[$scope]);
    }

    /** @return list<string> The scopes this Fiber sees. */
    public function activeScopes(): array
    {
        return array_keys(($this->ofThisFiber()->instances ?? []) + $this->instances);
    }

    /** Ends every scope, those of every Fiber included. */
    public function clear(): void
    {
        $this->instances = [];
        $this->fibers = null;
    }

    // ── Instances ────────────────────────────────────────────────────────

    /** @param \Closure(): mixed $factory */
    public function remember(string $scope, string $id, \Closure $factory): mixed
    {
        $owner = $this->ownerOf($scope);

        if (! isset($owner->instances[$scope])) {
            throw ScopeException::notActive($scope);
        }

        if (\array_key_exists($id, $owner->instances[$scope])) {
            return $owner->instances[$scope][$id];
        }

        $forgotten = $owner->forgotten[$id] ?? 0;
        $instance = $factory();

        // The factory may have ended the scope, replaced the id, or suspended while another Fiber built the same instance.
        if (! isset($owner->instances[$scope]) || $forgotten !== ($owner->forgotten[$id] ?? 0)) {
            return $instance;
        }

        return $owner->instances[$scope][$id] ??= $instance;
    }

    /** Drops the cached instance of $id from every scope. */
    public function forget(string $id): void
    {
        if (! $this->opened && null === $this->fibers) {
            return;
        }

        $this->forgotten[$id] = ($this->forgotten[$id] ?? 0) + 1;

        foreach (array_keys($this->instances) as $scope) {
            unset($this->instances[$scope][$id]);
        }

        foreach ($this->fibers ?? [] as $registry) {
            $registry->forget($id);
        }
    }

    public function has(string $scope, string $id): bool
    {
        return \array_key_exists($id, $this->ownerOf($scope)->instances[$scope] ?? []);
    }

    public function find(string $scope, string $id): mixed
    {
        $owner = $this->ownerOf($scope);

        if (! isset($owner->instances[$scope])) {
            throw ScopeException::notActive($scope);
        }

        return $owner->instances[$scope][$id] ?? null;
    }

    // ── Fibers ───────────────────────────────────────────────────────────

    private function open(string $scope): void
    {
        if (isset($this->instances[$scope])) {
            throw ScopeException::alreadyActive($scope);
        }

        $this->opened = true;
        $this->instances[$scope] = [];
    }

    /** The registry that holds the scope for this Fiber: its own when it began it, and this one when not. */
    private function ownerOf(string $scope): self
    {
        $own = $this->ofThisFiber();

        return isset($own->instances[$scope]) ? $own : $this;
    }

    private function ofThisFiber(): ?self
    {
        if (null === $this->fibers) {
            return null;
        }

        $fiber = \Fiber::getCurrent();

        return $fiber instanceof \Fiber ? $this->fibers[$fiber] ?? null : null;
    }
}
