<?php

declare(strict_types=1);

namespace Shop\Text;

final readonly class Json
{
    public function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string, mixed> */
    public function decode(string $json): array
    {
        $value = json_decode($json, true);

        return \is_array($value) ? $value : [];
    }
}
