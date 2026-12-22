<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

const CHANNEL = 'app';

/** One default of each kind of constant that a parameter may name. */
final class ServiceWithConstantDefaults extends ServiceWithInheritedConstants
{
    private const string SECRET = 'private';

    public function __construct(
        public readonly string $secret = self::SECRET,
        public readonly int $level = parent::LEVEL,
        public readonly string $region = parent::REGION,
        public readonly string $owner = ConfiguredService::DEFAULT_NAME,
        public readonly string $channel = CHANNEL,
        public readonly int $size = PHP_INT_SIZE,
        public readonly string $separator = \DIRECTORY_SEPARATOR,
    ) {}
}
