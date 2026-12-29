<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Lazy;

/**
 * Creates PHP 8.4 native lazy objects without generated proxy classes.
 *
 * A ghost is the real object, initialised on first property access, so its
 * identity is preserved and final and readonly classes work. The container
 * uses ghosts only; proxy() is offered to callers that need a separate
 * instance.
 *
 * Preconditions: classes are user-defined; the argument closure of
 * lazyConstruct() runs at most once.
 *
 * Thread-safety: the reflection cache is filled lazily; not for concurrent
 * writers.
 *
 * Side effects: initialisation runs the class constructor with the resolved
 * arguments.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Lazy\LazyFactory;
 *
 * final class Invoice
 * {
 *     public int $totalCents;
 *     public function __construct(int $cents) { $this->totalCents = $cents; }
 * }
 *
 * $factory = new LazyFactory();
 * $invoice = $factory->lazyConstruct(Invoice::class, static fn (): array => [4990]);
 *
 * assert($factory->isLazy($invoice));
 * assert($invoice->totalCents === 4990 && !$factory->isLazy($invoice));
 * ```
 *
 * References: PHP RFC "Lazy Objects"; ADR-001.
 *
 * @see https://wiki.php.net/rfc/lazy-objects
 *
 * @since 4.0.0
 *
 * @api
 */
final class LazyFactory
{
    /** @var array<string, \ReflectionClass<object>> */
    private array $reflectors = [];

    /**
     * Ghost whose initializer runs the class constructor with arguments
     * produced on demand. Classes without a constructor are initialised
     * with their property defaults.
     *
     * @template T of object
     *
     * @param class-string<T>          $class
     * @param \Closure(): list<mixed>  $arguments Evaluated only on initialisation.
     *
     * @return T
     */
    public function lazyConstruct(string $class, \Closure $arguments): object
    {
        $reflector = $this->reflect($class);
        $constructor = $reflector->getConstructor();

        return $reflector->newLazyGhost(static function (object $ghost) use ($constructor, $arguments): void {
            $constructor?->invokeArgs($ghost, $arguments());
        });
    }

    /**
     * @template T of object
     *
     * @param class-string<T>     $class
     * @param \Closure(T): void   $initializer Receives the ghost; must initialise it.
     *
     * @return T
     */
    public function ghost(string $class, \Closure $initializer): object
    {
        return $this->reflect($class)->newLazyGhost($initializer);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>  $class
     * @param \Closure(T): T   $factory Receives the proxy; returns the real instance.
     *
     * @return T
     */
    public function proxy(string $class, \Closure $factory): object
    {
        return $this->reflect($class)->newLazyProxy($factory);
    }

    public function isLazy(object $object): bool
    {
        return $this->reflect($object::class)->isUninitializedLazyObject($object);
    }

    /**
     * @template T of object
     *
     * @param T $object
     *
     * @return T
     */
    public function initialize(object $object): object
    {
        $this->reflect($object::class)->initializeLazyObject($object);

        return $object;
    }

    // ── Internals ────────────────────────────────────────────────────────

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return \ReflectionClass<T>
     */
    private function reflect(string $class): \ReflectionClass
    {
        /** @var \ReflectionClass<T> the cache holds ReflectionClass<object>; the analysers cannot tie an entry to the class-string it was stored under (E-077) */
        return $this->reflectors[$class] ??= new \ReflectionClass($class);
    }
}
