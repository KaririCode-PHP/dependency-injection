<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Container;

/**
 * Contract of the class ContainerCompiler generates, plugged into a container
 * with Container::fromCompiled().
 *
 * Preconditions: compiled definitions are consulted after instance() values
 * and before runtime bindings. Factories, pre-built instances and closure
 * contextual bindings are not compiled; runtimeBindings() and
 * runtimeContextualBindings() list what must be registered again.
 *
 * Thread-safety: implementations are stateless.
 *
 * Side effects: configure() registers decorators and class-name contextual
 * bindings on the container it receives.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
 * use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
 * use KaririCode\DependencyInjection\Core\Container;
 *
 * interface Mailer {}
 * final class SmtpMailer implements Mailer {}
 *
 * $container = new Container();
 * $container->singleton(Mailer::class, SmtpMailer::class);
 *
 * $file = sys_get_temp_dir() . '/services-' . getmypid() . '.php';
 * (new ContainerCompiler())->compile($container->freeze(), $file);
 * require $file;
 * unlink($file);
 * $definitions = new \KaririCode\DependencyInjection\Compiled\CompiledServices();
 *
 * assert($definitions instanceof CompiledDefinitions && $definitions->has(Mailer::class));
 *
 * $compiled = Container::fromCompiled($definitions);
 * assert($compiled->get(Mailer::class) instanceof SmtpMailer);
 * ```
 *
 * References: Symfony DependencyInjection, "Compiling the Container"; ADR-002.
 *
 * @since 4.0.0
 *
 * @api
 */
interface CompiledDefinitions
{
    public function has(string $id): bool;

    public function resolve(string $id, ResolutionContext $context): mixed;

    /** @return list<string> Service ids carrying $tag, in registration order. */
    public function tagged(string $tag): array;

    /**
     * Ids whose factory or instance bindings could not be compiled
     * (closures and objects are runtime state). They must be registered
     * again on the container after fromCompiled().
     *
     * @return list<string>
     */
    public function runtimeBindings(): array;

    /**
     * Contextual bindings given as closures, which cannot be compiled and
     * must be declared again with when()->needs()->give().
     *
     * @return array<string, list<string>> consumer → dependencies
     */
    public function runtimeContextualBindings(): array;

    /** Re-registers decorators and class-name contextual bindings. */
    public function configure(Container $container): void;
}
