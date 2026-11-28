<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final readonly class ConfiguredService
{
    public const string DEFAULT_NAME = 'kariri';

    /** @param array<string, int> $options */
    public function __construct(
        public string $name = self::DEFAULT_NAME,
        public Mode $mode = Mode::Fast,
        public array $options = ['retries' => 3],
        public int $max = \PHP_INT_MAX,
        /** @var list<Mode> */
        public array $modes = [Mode::Fast, Mode::Safe],
    ) {}
}
