<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ContainerException as ContainerFailure;

/**
 * A bound entry could not be built (codes 3111–3119, except 3114).
 *
 * Preconditions: the entry exists (has() is true); the cause is a parameter
 * that cannot be resolved, a missing dependency or a failing factory. Foreign
 * exceptions stay in getPrevious(): their messages are not copied into this
 * one, because they may carry user data (E-047).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     catch (ContainerException $failure) { $logger->error('build failed', ['code' => $failure->getCode()]); }
 *
 * References: Spec V4.3.3 §8.4 (ContainerFailure family), E-047;
 * kariricode/exception ContainerException; ADR-009;
 * PHP-FIG PSR-11 meta document §8.
 *
 * @see https://www.php-fig.org/psr/psr-11/meta/
 *
 * @since 4.0.0
 *
 * @api
 */
final class ContainerException extends ContainerFailure implements DependencyInjectionException
{
    private function __construct(DiCode $code, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function parameterNotResolvable(string $consumer, string $parameter): self
    {
        return new self(DiCode::ParameterNotResolvable, "Cannot resolve parameter '\${$parameter}' of '{$consumer}'.");
    }

    public static function resolutionFailed(string $id, \Throwable $previous): self
    {
        return new self(code: DiCode::ResolutionFailed, message: sprintf("Failed to resolve '%s': %s raised.", $id, $previous::class), previous: $previous);
    }

    public static function factoryError(string $id, \Throwable $previous): self
    {
        return new self(code: DiCode::FactoryError, message: sprintf("Factory for '%s' failed: %s raised.", $id, $previous::class), previous: $previous);
    }

    public static function dependencyNotFound(string $id, NotFoundException $previous): self
    {
        return new self(code: DiCode::DependencyNotFound, message: "Cannot build '{$id}': dependency '{$previous->serviceId}' not found.", previous: $previous);
    }
}
