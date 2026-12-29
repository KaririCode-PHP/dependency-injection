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
 * ```php
 * use KaririCode\DependencyInjection\Core\Binding\Scope;
 * use KaririCode\DependencyInjection\Core\Compiler\CompiledBindings;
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
 * assert($definitions instanceof CompiledBindings);
 * assert($definitions->binding(Mailer::class)?->scope === Scope::Singleton);
 * ```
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
