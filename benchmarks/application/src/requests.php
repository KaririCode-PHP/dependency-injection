<?php

declare(strict_types=1);

/**
 * The requests that every engine serves, in this order: 200, drawn from a
 * fixed seed. Of ten, about four show a product, two or three list a category,
 * two or three ask for a quote and one places an order.
 */

use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

$random = new Randomizer(new Xoshiro256StarStar(2026));
$items = static fn(int $most): string => json_encode(['items' => array_map(
    static fn(): array => ['product' => $random->getInt(1, 2000), 'quantity' => $random->getInt(1, 12)],
    range(1, $random->getInt(1, $most)),
)], JSON_THROW_ON_ERROR);
$requests = [];

for ($i = 0; $i < 200; $i++) {
    $draw = $random->getInt(1, 100);
    $requests[] = match (true) {
        $draw <= 40 => ['GET', '/products/' . $random->getInt(1, 2000), ''],
        $draw <= 65 => ['GET', '/products?category=categoria-' . $random->getInt(0, 39), ''],
        $draw <= 90 => ['POST', '/quotes', $items(5)],
        default => ['POST', '/orders', $items(3)],
    } + [3 => 'key-' . $random->getInt(1, 500), 4 => "request-{$i}"];
}

return $requests;
