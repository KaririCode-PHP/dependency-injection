<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ContainerException as ContainerFailure;

/**
 * A service requires itself, directly or through other services (code 3150).
 *
 * Preconditions: detected while resolving, whether the cycle runs through
 * constructors, factories, aliases or compiled code; the message lists the
 * whole chain.
 * The path is typed data, `$chain` (Specification 4.8.1 §8.4; ADR-010).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\CircularDependencyException;
 *
 * final class Orders { public function __construct(Billing $billing) {} }
 * final class Billing { public function __construct(Orders $orders) {} }
 *
 * try {
 *     (new Container())->get(Orders::class);
 * } catch (CircularDependencyException $refused) {
 *     assert($refused->chain === [Orders::class, Billing::class, Orders::class]);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: Specification 4.8.1 §8.4 (ContainerFailure family); kariricode/exception
 * ContainerException; ADR-004; ADR-009; ADR-010.
 *
 * @since 4.0.0
 *
 * @api
 */
final class CircularDependencyException extends ContainerFailure implements DependencyInjectionException
{
    /** @var list<string> The resolution path, first element to the repeated one. */
    public private(set) array $chain = [];

    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    /** @param list<string> $chain Resolution path, first element to the repeated one. */
    public static function detected(array $chain): self
    {
        $circular = new self(DiCode::CircularDependency, 'Circular dependency detected: ' . implode(' → ', $chain) . '.');
        $circular->chain = $chain;

        return $circular;
    }
}
