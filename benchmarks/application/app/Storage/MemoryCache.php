<?php

declare(strict_types=1);

namespace Shop\Storage;

use Shop\Settings;
use Shop\Time\Clock;

final class MemoryCache implements Cache
{
    /** @var array<string, array{int, mixed}> */
    private array $entries = [];

    public function __construct(
        private readonly Clock $clock,
        private readonly Settings $settings,
    ) {}

    public function remember(string $key, \Closure $make): mixed
    {
        $now = $this->clock->now()->getTimestamp();

        if (! isset($this->entries[$key]) || $this->entries[$key][0] < $now) {
            $this->entries[$key] = [$now + $this->settings->cacheSeconds, $make()];
        }

        return $this->entries[$key][1];
    }
}
