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
 * What a handler reads is typed data: `$serviceId`, `$consumer` and
 * `$parameter` (Specification 4.8.1 §8.4; ADR-010).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\ContainerException;
 * use KaririCode\DependencyInjection\Exception\DiCode;
 *
 * $container = new Container();
 * $container->bind('gateway', static fn () => throw new RuntimeException('missing API key'));
 *
 * try {
 *     $container->get('gateway');
 * } catch (ContainerException $refused) {
 *     assert($refused->getCode() === DiCode::FactoryError->value);
 *     assert($refused->getPrevious()?->getMessage() === 'missing API key');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: Specification 4.8.1 §8.4 (ContainerFailure family), E-047;
 * kariricode/exception ContainerException; ADR-009; ADR-010;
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
    /** The service the container could not build. */
    public private(set) ?string $serviceId = null;

    /** The class whose constructor parameter cannot be resolved. */
    public private(set) ?string $consumer = null;

    /** The parameter that cannot be resolved, without its "$". */
    public private(set) ?string $parameter = null;

    private function __construct(DiCode $code, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function parameterNotResolvable(string $consumer, string $parameter): self
    {
        $unresolvable = new self(DiCode::ParameterNotResolvable, "Cannot resolve parameter '\${$parameter}' of '{$consumer}'.");
        $unresolvable->consumer = $consumer;
        $unresolvable->parameter = $parameter;

        return $unresolvable;
    }

    public static function resolutionFailed(string $id, \Throwable $previous): self
    {
        $failed = new self(code: DiCode::ResolutionFailed, message: sprintf("Failed to resolve '%s': %s raised.", $id, $previous::class), previous: $previous);
        $failed->serviceId = $id;

        return $failed;
    }

    public static function factoryError(string $id, \Throwable $previous): self
    {
        $failed = new self(code: DiCode::FactoryError, message: sprintf("Factory for '%s' failed: %s raised.", $id, $previous::class), previous: $previous);
        $failed->serviceId = $id;

        return $failed;
    }

    public static function dependencyNotFound(string $id, NotFoundException $previous): self
    {
        $failed = new self(code: DiCode::DependencyNotFound, message: "Cannot build '{$id}': dependency '{$previous->serviceId}' not found.", previous: $previous);
        $failed->serviceId = $id;

        return $failed;
    }
}
