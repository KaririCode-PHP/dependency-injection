<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\NotFoundException as NotFoundFailure;
use Psr\Container\NotFoundExceptionInterface;

/**
 * The requested identifier has no entry (codes 3110 and 3114).
 *
 * Preconditions: thrown by get() only for the identifier that was asked
 * for; a missing dependency of that entry is a ContainerException (3115).
 * $serviceId names the missing identifier; has() is the non-throwing query.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\NotFoundException;
 *
 * try {
 *     (new Container())->get('mailer');
 * } catch (NotFoundException $refused) {
 *     assert($refused->serviceId === 'mailer');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: Specification 4.8.1 §8.4 (NotFound family) and §9.3 (E-036);
 * kariricode/exception NotFoundException; ADR-009; ADR-010;
 * PHP-FIG PSR-11 §1.1.2.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @since 4.0.0
 *
 * @api
 */
final class NotFoundException extends NotFoundFailure implements DependencyInjectionException, NotFoundExceptionInterface
{
    public private(set) string $serviceId = '';

    private function __construct(DiCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function serviceNotFound(string $id): self
    {
        $exception = new self(DiCode::ServiceNotFound, "Service '{$id}' not found in the container.");
        $exception->serviceId = $id;

        return $exception;
    }

    public static function notInstantiable(string $class): self
    {
        $exception = new self(
            DiCode::NotInstantiable,
            "'{$class}' is an interface, abstract class or has a non-public constructor; bind it to a concrete implementation.",
        );
        $exception->serviceId = $class;

        return $exception;
    }
}
