<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

/**
 * Compiled definitions that hold what a container reads seldom as constant
 * arrays: where each id leads, the decorators and the contextual bindings.
 * A boot takes them as they are, whatever their number, and nothing is built
 * to answer make().
 *
 * Preconditions: the tables say the same as binding() and configure().
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Compiler\CompiledTables;
 * use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
 * use KaririCode\DependencyInjection\Core\Container;
 *
 * interface Clock {}
 * final class UtcClock implements Clock {}
 *
 * $container = new Container();
 * $container->singleton(Clock::class, UtcClock::class);
 *
 * $file = sys_get_temp_dir() . '/tables-' . getmypid() . '.php';
 * (new ContainerCompiler())->compile($container->freeze(), $file, 'Tables');
 * require $file;
 * unlink($file);
 * $definitions = new \KaririCode\DependencyInjection\Compiled\Tables();
 *
 * assert($definitions instanceof CompiledTables);
 * assert($definitions->concrete(Clock::class) === UtcClock::class);
 * ```
 *
 * References: ADR-015.
 *
 * @see https://www.php.net/manual/en/opcache.preloading.php
 * @since 5.5.0
 *
 * @api
 */
interface CompiledTables extends CompiledBindings
{
    /** The class that $id is bound to, or the id that it stands for; null for an id without a compiled binding. */
    public function concrete(string $id): ?string;

    /** @return array<string, list<array{string, int}>> service id → class and priority of each decorator, in the order of registration */
    public function decorators(): array;

    /** @return array<string, array<string, string>> consumer → dependency → class or id that it gets there */
    public function contextualBindings(): array;
}
