<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DependencyInjection\Core\Binding\BindingRegistry;
use KaririCode\DependencyInjection\Core\Binding\ContextualBindingRegistry;
use KaririCode\DependencyInjection\Core\Binding\DecoratorRegistry;
use KaririCode\DependencyInjection\Core\Container;
use Psr\Container\ContainerInterface;

/**
 * Frozen service graph handed from Container::freeze() to the compiler.
 *
 * Preconditions: the three registries are frozen. `$provided` names what the
 * running container gets outside the bindings: itself, instance() values and
 * the ids of deferred providers.
 *
 * Thread-safety: immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 *
 * interface Mailer {}
 * final class SmtpMailer implements Mailer {}
 *
 * $container = new Container();
 * $container->bind(Mailer::class, SmtpMailer::class);
 *
 * $source = $container->freeze();
 *
 * assert($source->resolves(Mailer::class));
 * assert(!$source->resolves('mailer.dsn'));
 * ```
 *
 * References: ARFA 1.3 P1; ADR-002, ADR-003, ADR-012.
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class CompilationSource
{
    /** @param list<string> $provided */
    public function __construct(
        public BindingRegistry $bindings,
        public ContextualBindingRegistry $contextual,
        public DecoratorRegistry $decorators,
        public array $provided = [Container::class, ContainerInterface::class, BindableContainer::class],
    ) {}

    /** Whether the running container will answer get() for the id. */
    public function resolves(string $id): bool
    {
        return $this->bindings->has($id)
            || \in_array(needle: $id, haystack: $this->provided, strict: true)
            || (class_exists($id) && new \ReflectionClass($id)->isInstantiable());
    }
}
