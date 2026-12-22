<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Support;

use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use PHPUnit\Framework\Assert;
use Psr\EventDispatcher\EventDispatcherInterface;

/** Configures a container, compiles it to a file of its own and loads it back. */
final class Compile
{
    /** @param \Closure(Container): mixed $configure */
    public static function container(\Closure $configure, ?EventDispatcherInterface $events = null): Container
    {
        $source = new Container();
        $configure($source);

        return Container::fromCompiled(self::definitions($source), $events);
    }

    public static function definitions(Container $source): CompiledDefinitions
    {
        $class = 'Compiled' . bin2hex(random_bytes(6));
        $path = sys_get_temp_dir() . "/{$class}.php";

        try {
            new ContainerCompiler()->compile(source: $source->freeze(), outputPath: $path, className: $class, namespace: __NAMESPACE__);
            require $path;
        } finally {
            is_file($path) && unlink($path);
        }

        $fqcn = __NAMESPACE__ . '\\' . $class;
        $definitions = new $fqcn();
        Assert::assertInstanceOf(CompiledDefinitions::class, $definitions);

        return $definitions;
    }
}
