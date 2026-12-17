<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Binding\BindingRegistry;
use KaririCode\DependencyInjection\Core\Binding\ContextualBindingRegistry;
use KaririCode\DependencyInjection\Core\Binding\DecoratorRegistry;

/**
 * Frozen service graph handed from Container::freeze() to the compiler.
 *
 * Preconditions: the three registries are frozen.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $compiler->compile($container->freeze(), $path);
 *
 * References: ARFA 1.3 P1; ADR-002, ADR-003.
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class CompilationSource
{
    public function __construct(
        public BindingRegistry $bindings,
        public ContextualBindingRegistry $contextual,
        public DecoratorRegistry $decorators,
    ) {}
}
