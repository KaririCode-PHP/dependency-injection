<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationFailure;

/**
 * A discovery entry names no class, so nothing can be registered from it
 * (code 3163).
 *
 * Preconditions: raised by ClassDiscoveryBridge for an object without a
 * public string `name` or `className`, before the container changes.
 * What a handler reads is typed data: `$type` (Specification 4.8.1 §8.4).
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Exception\UnnamedMetadataException;
 * use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
 *
 * try {
 *     (new ClassDiscoveryBridge(new Container()))->registerFromMetadata([new stdClass()]);
 * } catch (UnnamedMetadataException $refused) {
 *     assert($refused->type === 'stdClass');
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
final class UnnamedMetadataException extends ConfigurationFailure implements DependencyInjectionException
{
    /** The type of the entry; its content is not copied (E-047). */
    public private(set) ?string $type = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: DiCode::UnnamedMetadata, message: $message);
    }

    public static function ofType(string $type): self
    {
        $unnamed = new self("Cannot register an entry of type '{$type}': it has no public string \$name or \$className.");
        $unnamed->type = $type;

        return $unnamed;
    }
}
