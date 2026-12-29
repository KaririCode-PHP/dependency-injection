<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * The service graph could not be compiled or written (codes 3130–3139).
 *
 * Preconditions: raised at build or deploy time by ContainerCompiler, never
 * while a request is served.
 * Each named constructor states one rule; what a handler reads is typed
 * data: `$path`, `$className`, `$serviceId` and `$generatedLine` (Specification
 * 4.8.1 §8.4; ADR-010).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Compiler\ContainerCompiler;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\CompilationException;
 *
 * $notADirectory = __FILE__ . '/services.php';   // the parent is a file
 * $source = (new Container())->freeze();
 *
 * try {
 *     (new ContainerCompiler())->compile($source, $notADirectory);
 * } catch (CompilationException $refused) {
 *     assert($refused->path === $notADirectory);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: Specification 4.8.1 §8.4 (Configuration family); kariricode/exception
 * ConfigurationException; ADR-002; ADR-009; ADR-010.
 *
 * @since 4.0.0
 *
 * @api
 */
final class CompilationException extends ConfigurationFailure implements DependencyInjectionException
{
    /** The file the compiled definitions go to. */
    public private(set) ?string $path = null;

    /** The name that is not a valid PHP class or namespace name. */
    public private(set) ?string $className = null;

    /** The service whose binding does not compile. */
    public private(set) ?string $serviceId = null;

    /** The line of the generated code that does not parse. */
    public private(set) ?int $generatedLine = null;

    private function __construct(DiCode $code, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function parentNotADirectory(string $path): self
    {
        $failed = new self(DiCode::CompilationWriteFailed, "Cannot write compiled definitions to '{$path}': parent path exists and is not a directory.");
        $failed->path = $path;

        return $failed;
    }

    public static function directoryNotCreated(string $path): self
    {
        $failed = new self(DiCode::CompilationWriteFailed, "Cannot write compiled definitions to '{$path}': cannot create directory.");
        $failed->path = $path;

        return $failed;
    }

    public static function temporaryFileNotWritten(string $path): self
    {
        $failed = new self(DiCode::CompilationWriteFailed, "Cannot write compiled definitions to '{$path}': cannot write temporary file.");
        $failed->path = $path;

        return $failed;
    }

    public static function renameFailed(string $path): self
    {
        $failed = new self(DiCode::CompilationWriteFailed, "Cannot write compiled definitions to '{$path}': atomic rename failed.");
        $failed->path = $path;

        return $failed;
    }

    public static function invalidClassName(string $name): self
    {
        $invalid = new self(DiCode::InvalidCompiledClassName, "'{$name}' is not a valid PHP class or namespace name.");
        $invalid->className = $name;

        return $invalid;
    }

    public static function bindingNotCompilable(string $id): self
    {
        $uncompilable = new self(DiCode::UncompilableService, "Cannot compile '{$id}': only class and alias bindings compile.");
        $uncompilable->serviceId = $id;

        return $uncompilable;
    }

    /** PHP's own message stays in the previous exception. */
    public static function generatedCodeInvalid(\ParseError $error): self
    {
        $invalid = new self(
            code: DiCode::InvalidGeneratedCode,
            message: "Generated code failed the syntax check on line {$error->getLine()}.",
            previous: $error,
        );
        $invalid->generatedLine = $error->getLine();

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, such as renameFailed() (Specification 4.8.1 §8.4; ADR-010).
     */
    public static function writeFailed(string $path, string $reason): self
    {
        $failed = new self(DiCode::CompilationWriteFailed, "Cannot write compiled definitions to '{$path}': {$reason}.");
        $failed->path = $path;

        return $failed;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use bindingNotCompilable() (Specification 4.8.1 §8.4; ADR-010).
     */
    public static function unresolvableService(string $id, string $reason): self
    {
        $uncompilable = new self(DiCode::UncompilableService, "Cannot compile '{$id}': {$reason}.");
        $uncompilable->serviceId = $id;

        return $uncompilable;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use generatedCodeInvalid(), which keeps PHP's message in the previous exception (Specification 4.8.1 §8.4; ADR-010).
     */
    public static function invalidGeneratedCode(string $reason): self
    {
        return new self(DiCode::InvalidGeneratedCode, "Generated code failed the syntax check: {$reason}.");
    }
}
