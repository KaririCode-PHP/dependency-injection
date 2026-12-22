<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Binding\Binding;

/**
 * Compiled definitions that also say what they were compiled from: the
 * binding of each service, and the classes without one that the bound
 * services need.
 *
 * Preconditions: has() stays false for a class without a binding, because one
 * registered at run time takes its place; resolve() accepts it.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $definitions->binding(LoggerInterface::class)?->scope; // Scope::Singleton
 *     $definitions->autowires(OrderService::class); // a constructor asks for it, nothing binds it
 *
 * References: ADR-013.
 *
 * @since 5.2.0
 *
 * @api
 */
interface CompiledBindings extends CompiledDefinitions
{
    public function binding(string $id): ?Binding;

    public function autowires(string $id): bool;
}
