<?php

declare(strict_types=1);

namespace Shop\Http;

final readonly class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        public int $status,
        public string $body,
        public array $headers = [],
    ) {}

    public function with(string $header, string $value): self
    {
        return new self($this->status, $this->body, [...$this->headers, $header => $value]);
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }

        echo $this->body;
    }
}
