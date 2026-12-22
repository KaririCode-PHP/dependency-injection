<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

/**
 * Compiled definitions that also build the classes without a binding that
 * the bound services need, which would otherwise be read by reflection on
 * every request.
 *
 * Preconditions: has() stays false for such a class, because a binding
 * registered at run time takes its place; resolve() accepts it.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $definitions->autowires(OrderService::class); // a constructor asks for it, nothing binds it
 *
 * References: ADR-013.
 *
 * @since 5.2.0
 *
 * @api
 */
interface AutowiredDefinitions extends CompiledDefinitions
{
    public function autowires(string $id): bool;
}
