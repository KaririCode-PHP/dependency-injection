<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Contract\Exception\ContainerFailure;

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
 * PHP-FIG PSR-11 meta document §8.
 *
 * @see https://www.php-fig.org/psr/psr-11/meta/
 *
 * @since 4.0.0
 */
final class ContainerException extends DependencyInjectionException implements ContainerFailure
{
    public static function parameterNotResolvable(string $consumer, string $parameter): self
    {
        return new self("Cannot resolve parameter '\${$parameter}' of '{$consumer}'.", 3111);
    }

    public static function resolutionFailed(string $id, \Throwable $previous): self
    {
        return new self(sprintf("Failed to resolve '%s': %s raised.", $id, $previous::class), 3112, $previous);
    }

    public static function factoryError(string $id, \Throwable $previous): self
    {
        return new self(sprintf("Factory for '%s' failed: %s raised.", $id, $previous::class), 3113, $previous);
    }

    public static function dependencyNotFound(string $id, NotFoundException $previous): self
    {
        return new self("Cannot build '{$id}': dependency '{$previous->serviceId}' not found.", 3115, $previous);
    }
}
