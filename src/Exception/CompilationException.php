<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * The service graph could not be compiled or written (codes 3130–3139).
 *
 * Preconditions: raised at build or deploy time by ContainerCompiler, never
 * while a request is served.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $compiler->compile($container->freeze(), '/read-only/Services.php'); // 3130
 *
 * References: Spec V4.3.3 §8.4 (Configuration family); ADR-002.
 *
 * @since 4.0.0
 */
final class CompilationException extends DependencyInjectionException implements Configuration
{
    public static function writeFailed(string $path, string $reason): self
    {
        return new self("Cannot write compiled definitions to '{$path}': {$reason}.", 3130);
    }

    public static function invalidClassName(string $name): self
    {
        return new self("'{$name}' is not a valid PHP class or namespace name.", 3131);
    }

    public static function unresolvableService(string $id, string $reason): self
    {
        return new self("Cannot compile '{$id}': {$reason}.", 3132);
    }

    public static function invalidGeneratedCode(string $reason): self
    {
        return new self("Generated code failed the syntax check: {$reason}.", 3133);
    }
}
