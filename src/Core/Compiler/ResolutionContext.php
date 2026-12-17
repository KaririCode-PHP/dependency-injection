<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Binding\DecoratorRegistry;

/**
 * Narrow view of container internals for generated code: closures over
 * private container methods, so the container stays final and its public API
 * does not grow.
 *
 * Preconditions: built by Container only.
 *
 * Thread-safety: immutable; shares the container's caches.
 *
 * Side effects: the closures cache singletons and scoped instances, build
 * services and apply decorators.
 *
 * Example:
 *
 *     return $c->singleton('clock', static fn(): mixed => $c->decorate('clock', new \App\SystemClock()));
 *
 * References: Spec V4.3.3 §6.1 (final concrete classes); ADR-002.
 *
 * @internal Consumed by generated code only.
 *
 * @since 4.0.0
 */
final readonly class ResolutionContext
{
    /**
     * @param \Closure(string): mixed                             $get
     * @param \Closure(string): bool                              $has
     * @param \Closure(string, \Closure(): mixed): mixed          $singleton
     * @param \Closure(string, string, \Closure(): mixed): mixed  $scoped
     * @param \Closure(string, mixed): mixed                      $decorate
     * @param \Closure(class-string): object                      $lazy
     * @param \Closure(class-string): object                      $autowire
     */
    public function __construct(
        private \Closure $get,
        private \Closure $has,
        private \Closure $singleton,
        private \Closure $scoped,
        private \Closure $decorate,
        private \Closure $lazy,
        private \Closure $autowire,
        private DecoratorRegistry $decorators,
    ) {}

    public function get(string $id): mixed
    {
        return ($this->get)($id);
    }

    public function has(string $id): bool
    {
        return ($this->has)($id);
    }

    /** @param \Closure(): mixed $factory */
    public function singleton(string $id, \Closure $factory): mixed
    {
        return ($this->singleton)($id, $factory);
    }

    /** @param \Closure(): mixed $factory */
    public function scoped(string $scope, string $id, \Closure $factory): mixed
    {
        return ($this->scoped)($scope, $id, $factory);
    }

    /** Skips the container round-trip when $id has no decorators (hot path). */
    public function decorate(string $id, mixed $instance): mixed
    {
        return $this->decorators->has($id) ? ($this->decorate)($id, $instance) : $instance;
    }

    /** @param class-string $class */
    public function lazy(string $class): object
    {
        return ($this->lazy)($class);
    }

    /**
     * Reflection-based build, used when arguments cannot be compiled.
     *
     * @param class-string $class
     */
    public function autowire(string $class): object
    {
        return ($this->autowire)($class);
    }
}
