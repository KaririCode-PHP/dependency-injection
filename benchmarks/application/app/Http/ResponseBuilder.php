<?php

declare(strict_types=1);

namespace Shop\Http;

use Shop\Text\Json;
use Shop\Text\MoneyFormatter;
use Shop\Text\Translator;

/** Holds the answer while it is put together, so each one who needs it gets a new one. */
final class ResponseBuilder
{
    private int $status = 200;

    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(
        private readonly Json $json,
        private readonly MoneyFormatter $money,
        private readonly Translator $translator,
    ) {}

    public function status(int $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function with(string $name, mixed $value): self
    {
        $this->data[$name] = $value;

        return $this;
    }

    public function money(string $name, int $cents): self
    {
        return $this->with($name, ['cents' => $cents, 'text' => $this->money->format($cents)]);
    }

    public function message(string $key): self
    {
        return $this->with('message', $this->translator->translate($key));
    }

    public function build(): Response
    {
        return new Response($this->status, $this->json->encode($this->data), ['Content-Type' => 'application/json']);
    }
}
