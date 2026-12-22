<?php

declare(strict_types=1);

namespace Shop\Order;

use Shop\Text\Json;
use Shop\Text\Translator;

/** Collects what is wrong with one body, so each one who needs it gets a new one. */
final class QuoteValidator
{
    /** @var list<string> */
    public private(set) array $errors = [];

    public function __construct(
        private readonly Json $json,
        private readonly Translator $translator,
    ) {}

    /** @return array<int, int> Product id => quantity. */
    public function items(string $body): array
    {
        $items = [];

        foreach ($this->json->decode($body)['items'] ?? [] as $item) {
            $quantity = $item['quantity'] ?? 0;
            \is_int($quantity) && $quantity >= 1 && $quantity <= 99 ? $items[(int) ($item['product'] ?? 0)] = $quantity : $this->reject('quote.quantity');
        }

        $items === [] && $this->reject('quote.empty');

        return $items;
    }

    public function reject(string $message): void
    {
        $this->errors[] = $this->translator->translate($message);
    }
}
