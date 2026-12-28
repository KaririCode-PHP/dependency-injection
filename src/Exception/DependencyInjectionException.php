<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use Psr\Container\ContainerExceptionInterface;

/**
 * Marks the container's own exceptions: catch it for any container failure.
 *
 * Every exception of this package extends the kariricode/exception base of
 * exactly one kariricode/contract 2.11 family (NotFound, ContainerFailure or
 * Configuration), implements this interface and the PSR-11 exception
 * interfaces, and carries a DiCode case from block 3100–3169 in errorCode.
 * The container uses the interface to tell its own failures, which pass
 * through, from foreign ones, which it wraps.
 *
 * Preconditions: implemented only by the exceptions in this namespace, each
 * built through its named factories.
 *
 * Thread-safety: an exception is immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
 * use KaririCode\DependencyInjection\Exception\DiCode;
 *
 * try {
 *     (new Container())->get('mailer');
 * } catch (DependencyInjectionException $refused) {
 *     assert($refused->getCode() === DiCode::ServiceNotFound->value);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: Specification 4.8.1 §8.4 (exception families) and §8.5 (fail fast);
 * PHP-FIG PSR-11 §1.2; kariricode/exception CODE-BLOCKS.md (DI 3100–3169);
 * ADR-009.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @since 4.0.0
 *
 * @api
 */
interface DependencyInjectionException extends ExceptionInterface, ContainerExceptionInterface {}
