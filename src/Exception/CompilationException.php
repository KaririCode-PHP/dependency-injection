<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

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
 * References: Spec V4.3.3 §8.4 (Configuration family); kariricode/exception
 * ConfigurationException; ADR-002; ADR-009.
 *
 * @since 4.0.0
 *
 * @api
 */
final class CompilationException extends ConfigurationFailure implements DependencyInjectionException
{
    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function writeFailed(string $path, string $reason): self
    {
        return new self(DiCode::CompilationWriteFailed, "Cannot write compiled definitions to '{$path}': {$reason}.");
    }

    public static function invalidClassName(string $name): self
    {
        return new self(DiCode::InvalidCompiledClassName, "'{$name}' is not a valid PHP class or namespace name.");
    }

    public static function unresolvableService(string $id, string $reason): self
    {
        return new self(DiCode::UncompilableService, "Cannot compile '{$id}': {$reason}.");
    }

    public static function invalidGeneratedCode(string $reason): self
    {
        return new self(DiCode::InvalidGeneratedCode, "Generated code failed the syntax check: {$reason}.");
    }
}
