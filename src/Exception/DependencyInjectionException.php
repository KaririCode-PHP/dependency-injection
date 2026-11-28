<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use Psr\Container\ContainerExceptionInterface;

/**
 * Root of the container's exceptions: catch it for any container failure.
 *
 * Every concrete exception implements exactly one family of
 * kariricode/contract 2.11 (NotFound, ContainerFailure or Configuration) and
 * the PSR-11 exception interfaces, so the edge maps it by family and PSR-11
 * consumers keep working. Codes come from the registered range 3100–3169:
 *   3100–3109  registration (Configuration)
 *   3110–3119  resolution (NotFound 3110/3114, ContainerFailure otherwise)
 *   3120–3129  scope lifecycle (ContainerFailure)
 *   3130–3139  compilation (Configuration)
 *   3150–3159  circular dependencies (ContainerFailure)
 *   3160–3169  attribute discovery (Configuration)
 *
 * Preconditions: built only through the named factories of the subclasses;
 * the constructor is final and protected.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try { $container->get($id); } catch (DependencyInjectionException $failure) { $failure->getCode(); }
 *
 * References: Spec V4.3.3 §8.4 (exception families) and §8.5 (fail fast);
 * PHP-FIG PSR-11 §1.2; ecosystem error-code registry (DI 3100–3169).
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @since 4.0.0
 */
abstract class DependencyInjectionException extends \RuntimeException implements
    ExceptionInterface,
    ContainerExceptionInterface
{
    final protected function __construct(string $message, int $code, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
