<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Integration\Console;

use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
use KaririCode\DependencyInjection\Integration\DiscoveredContainer;

/**
 * container:compile: writes the file that DiscoveredContainer::load() reads
 * on the next boot.
 *
 * Preconditions: the container that builds this command came from
 * DiscoveredContainer::load(), and the providers of the application have
 * registered on it.
 *
 * Thread-safety: the file is replaced in one step, so a request reads the old
 * one or the new one.
 *
 * Side effects: freezes the container and writes the file; one line to
 * Output; exit 1 when the graph is broken, and the file stays as it was.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Console\Core\Input\ArrayInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Enum\ExitCode;
 * use KaririCode\DependencyInjection\Integration\Console\CompileContainerCommand;
 * use KaririCode\DependencyInjection\Integration\DiscoveredContainer;
 *
 * $directory = sys_get_temp_dir() . '/app-' . getmypid();
 * mkdir($directory);
 * $discovered = new DiscoveredContainer([$directory], $directory . '/container.php');
 * $command = new CompileContainerCommand($discovered, $discovered->load());
 * $output = new BufferedOutput();
 *
 * $exit = $command->execute(new ArrayInput(), $output);   // bin/console container:compile
 *
 * assert($exit === ExitCode::Success && is_file($directory . '/container.php'));
 * unlink($directory . '/container.php');
 * rmdir($directory);
 * ```
 *
 * References: ADR-014; kariricode/console Command.
 *
 * @since 5.2.0
 *
 * @api
 */
#[AsCommand(name: 'container:compile', description: 'Compile the services that the application declares with attributes')]
final class CompileContainerCommand implements Command
{
    public private(set) string $name = 'container:compile';

    public private(set) string $description = 'Compile the services that the application declares with attributes';

    public function __construct(
        private readonly DiscoveredContainer $discovered,
        private readonly Container $booted,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void {}

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        try {
            $this->discovered->compile($this->booted);
        } catch (DependencyInjectionException $exception) {
            $output->writeln('<e>✗ ' . AnsiFormatter::escape($exception->getMessage()) . '</e>');

            return ExitCode::Failure;
        }

        $output->writeln('<info>  compiled</info>  ' . AnsiFormatter::escape($this->discovered->file));

        return ExitCode::Success;
    }
}
