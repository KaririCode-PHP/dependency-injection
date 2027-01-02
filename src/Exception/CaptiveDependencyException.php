<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ContainerException as ContainerFailure;

/**
 * A shared service would be given one that belongs to a scope, and would
 * keep it for the requests that follow (code 3122).
 *
 * Preconditions: raised when the shared service is built, and when it is
 * compiled; a lazy one is refused when it is used. Only what the container
 * gives by itself counts: an argument of the constructor or of a decorator,
 * directly, through an alias or through a service that is not shared.
 * The path and the scope are typed data, `$chain` and `$scope`
 * (Specification 4.8.1 §8.4; ADR-010).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\CaptiveDependencyException;
 *
 * final class CurrentUser {}
 * final class Cart { public function __construct(public CurrentUser $user) {} }
 *
 * $container = new Container();
 * $container->scoped(CurrentUser::class);
 * $container->singleton(Cart::class);
 * $container->beginScope('request');
 *
 * try {
 *     $container->get(Cart::class);
 * } catch (CaptiveDependencyException $refused) {
 *     assert($refused->chain === [Cart::class, CurrentUser::class]);
 *     assert($refused->scope === 'request');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: Specification 4.8.1 §8.4 (ContainerFailure family) and §12;
 * Seemann, "Captive Dependency" (2014); ADR-012.
 *
 * @since 5.5.0
 *
 * @api
 */
final class CaptiveDependencyException extends ContainerFailure implements DependencyInjectionException
{
    /** @var list<string> The way from the shared service, first, to the scoped one, last. */
    public private(set) array $chain = [];

    /** The scope that the last one belongs to. */
    public private(set) ?string $scope = null;

    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    /** @param list<string> $chain The way from the shared service, first, to the scoped one, last. */
    public static function heldByShared(array $chain, string $scope): self
    {
        $shared = (string) reset($chain);
        $scoped = (string) end($chain);
        $captive = new self(DiCode::CaptiveDependency, "'{$shared}' is shared and would keep '{$scoped}' after its scope '{$scope}' ends: " . implode(' → ', $chain) . ". Register '{$shared}' in that scope, or pass '{$scoped}' to the method that uses it.");
        $captive->chain = $chain;
        $captive->scope = $scope;

        return $captive;
    }
}
