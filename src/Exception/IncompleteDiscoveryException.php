<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * A scan failed on some of its files, so a service may be missing from what
 * it found (code 3164).
 *
 * Preconditions: raised by ClassDiscoveryBridge::registerFromDiscovery(),
 * before the container changes. What a handler reads is typed data:
 * `$failed` (Specification 4.8.1 §8.4).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\ClassDiscovery\Core\Result\DiscoveryResult;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\IncompleteDiscoveryException;
 * use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
 *
 * // what a scan returns when one of its files could not be read
 * $found = new DiscoveryResult(errors: ['src/Billing.php' => 'Permission denied']);
 *
 * try {
 *     (new ClassDiscoveryBridge(new Container()))->registerFromDiscovery($found);
 * } catch (IncompleteDiscoveryException $refused) {
 *     assert($refused->failed === ['src/Billing.php']);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: Specification 4.8.1 §8.4 (Configuration family, one code per
 * class); kariricode/exception ConfigurationException; ADR-009; ADR-011.
 *
 * @since 5.2.0
 *
 * @api
 */
final class IncompleteDiscoveryException extends ConfigurationFailure implements DependencyInjectionException
{
    /** @var list<string> The files or classes that failed; the reasons stay in the result of the scan (E-047). */
    public private(set) array $failed = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: DiCode::IncompleteDiscovery, message: $message);
    }

    /** @param list<string> $failed */
    public static function failedOn(array $failed): self
    {
        $incomplete = new self(sprintf('Cannot register a discovery with %d failure(s): %s.', \count($failed), implode(', ', \array_slice(array: $failed, offset: 0, length: 5))));
        $incomplete->failed = $failed;

        return $incomplete;
    }
}
