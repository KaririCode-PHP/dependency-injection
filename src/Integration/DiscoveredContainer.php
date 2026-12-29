<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Integration;

use KaririCode\ClassDiscovery\Core\Scanner\AttributeScanner;
use KaririCode\DependencyInjection\Core\Compiler\CompilationSource;
use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The container of an application that declares its services with
 * attributes. load() reads the file that compile() wrote; while there is
 * none, it scans the directories.
 *
 * Preconditions: kariricode/class-discovery is installed. What providers and
 * the application bind, they bind on every boot, compiled or not.
 *
 * Thread-safety: load() while the application boots, before it serves.
 *
 * Side effects: load() binds this object in the container, where
 * container:compile finds it. compile() freezes the booted container and
 * writes the file in one step. A file that exists is not compared with the
 * code: compile on each deployment, and delete it to scan again.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Integration\DiscoveredContainer;
 *
 * $directory = sys_get_temp_dir() . '/app-' . getmypid();
 * mkdir($directory);
 * $source = '<?php #[\KaririCode\DependencyInjection\Attribute\Singleton] final class Catalog {}';
 * file_put_contents($directory . '/Catalog.php', $source);
 * require $directory . '/Catalog.php';   // an application autoloads it
 *
 * $discovered = new DiscoveredContainer([$directory], $directory . '/cache/container.php');
 * $container = $discovered->load();      // scans: there is no compiled file yet
 * $discovered->compile($container);
 *
 * assert($container->get('Catalog')::class === 'Catalog' && is_file($discovered->file));
 * array_map(unlink(...), [$discovered->file, $directory . '/Catalog.php']);
 * rmdir($directory . '/cache');
 * rmdir($directory);
 * ```
 *
 * References: ADR-011, ADR-013, ADR-014.
 *
 * @since 5.2.0
 *
 * @api
 */
final readonly class DiscoveredContainer
{
    /**
     * @param list<string> $directories where the classes with the DI attributes are
     * @param string       $file        what compile() writes and load() reads
     * @param string       $className   the class in the file; another one where a process loads two applications
     */
    public function __construct(
        private array $directories,
        public string $file,
        private ?EventDispatcherInterface $events = null,
        private string $className = ContainerCompiler::DEFAULT_CLASS,
    ) {}

    /** @throws DependencyInjectionException when the scan fails on a file or a class is refused */
    public function load(): Container
    {
        $container = is_file($this->file) ? Container::fromCompiled($this->definitions(), $this->events) : $this->scan();
        $container->instance(self::class, $this);

        return $container;
    }

    /**
     * Compiles the services that a new scan finds. What the booted container
     * has besides them is bound again on the next boot.
     *
     * @throws DependencyInjectionException when the graph is broken or the file cannot be written
     */
    public function compile(Container $booted): void
    {
        $found = $this->scan()->freeze();
        $running = $booted->freeze();

        new ContainerCompiler()->compile(
            source: new CompilationSource(
                bindings: $found->bindings,
                contextual: $running->contextual,
                decorators: $found->decorators,
                provided: [...$running->provided, ...array_map(\strval(...), array_keys($running->bindings->all()))],
            ),
            outputPath: $this->file,
            className: $this->className,
        );
    }

    private function scan(): Container
    {
        $container = new Container($this->events);
        $found = new AttributeScanner()->scanForAttributes(ClassDiscoveryBridge::ATTRIBUTES, $this->directories);
        new ClassDiscoveryBridge($container)->registerFromDiscovery($found);

        return $container;
    }

    private function definitions(): CompiledDefinitions
    {
        /** @psalm-suppress UnresolvableInclude The path is the application's, known only at run time (E-077) */
        require_once $this->file;

        $class = ContainerCompiler::DEFAULT_NAMESPACE . '\\' . $this->className;
        \assert(is_subclass_of($class, CompiledDefinitions::class), 'compile() wrote this class to the file.');

        return new $class();
    }
}
