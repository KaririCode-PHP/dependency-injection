<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * A service of the graph being compiled needs something that nothing
 * provides (code 3134), so it could only fail when it is requested.
 *
 * Preconditions: raised by GraphCheck, before any code is generated. What a
 * handler reads is typed data: `$serviceId`, `$consumer` and `$parameter`
 * (Specification 4.8.1 §8.4).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $container->bind('mailer', SmtpMailer::class); // __construct(string $dsn)
 *     $compiler->compile($container->freeze(), $path); // 3134, $dsn
 *
 * References: Specification 4.8.1 §8.4 (Configuration family, one code per
 * class); kariricode/exception ConfigurationException; ADR-009; ADR-012.
 *
 * @since 5.2.0
 *
 * @api
 */
final class IncompleteGraphException extends ConfigurationFailure implements DependencyInjectionException
{
    /** The id that cannot be built, or that nothing provides. */
    public private(set) ?string $serviceId = null;

    /** The service or the class that asks for what is missing. */
    public private(set) ?string $consumer = null;

    /** The constructor parameter without a value. */
    public private(set) ?string $parameter = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: DiCode::IncompleteGraph, message: $message);
    }

    public static function missingService(string $id, string $consumer): self
    {
        $incomplete = new self("Cannot compile '{$consumer}': it needs '{$id}', which nothing provides.");
        $incomplete->serviceId = $id;
        $incomplete->consumer = $consumer;

        return $incomplete;
    }

    public static function missingArgument(string $id, string $class, string $parameter): self
    {
        $incomplete = new self("Cannot compile '{$id}': nothing provides \${$parameter} of {$class}.");
        $incomplete->serviceId = $id;
        $incomplete->consumer = $class;
        $incomplete->parameter = $parameter;

        return $incomplete;
    }
}
