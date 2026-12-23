<?php

declare(strict_types=1);

namespace Shop\Text;

use Shop\Settings;

final readonly class Translator
{
    private const array MESSAGES = [
        'pt_BR' => ['quote.empty' => 'O orçamento não tem itens.', 'quote.quantity' => 'A quantidade deve estar entre 1 e 99.', 'quote.product' => 'O produto não existe.', 'order.thanks' => 'Obrigado pelo pedido!', 'not_found' => 'Não encontrado.', 'unauthorized' => 'Informe uma chave válida.'],
        'en_US' => ['quote.empty' => 'The quote has no items.', 'quote.quantity' => 'The quantity must be from 1 to 99.', 'quote.product' => 'There is no such product.', 'order.thanks' => 'Thank you for your order!', 'not_found' => 'Not found.', 'unauthorized' => 'Send a valid key.'],
    ];

    /** @var array<string, string> */
    private array $messages;

    public function __construct(Settings $settings)
    {
        $this->messages = self::MESSAGES[$settings->locale];
    }

    public function translate(string $key): string
    {
        return $this->messages[$key] ?? $key;
    }
}
