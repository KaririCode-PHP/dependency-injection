<?php

declare(strict_types=1);

namespace Shop\Http;

use Shop\Customer\Customer;

final readonly class Request
{
    public function __construct(
        public string $method,
        public string $path,
        public string $query = '',
        public string $key = '',
        public string $body = '',
        public string $id = '',
        public ?Customer $customer = null,
    ) {}

    public static function fromGlobals(): self
    {
        $target = explode('?', (string) $_SERVER['REQUEST_URI'], 2);

        return new self($_SERVER['REQUEST_METHOD'], $target[0], $target[1] ?? '', $_SERVER['HTTP_X_API_KEY'] ?? '', (string) file_get_contents('php://input'), $_SERVER['HTTP_X_REQUEST_ID'] ?? '');
    }

    public function from(Customer $customer): self
    {
        return new self($this->method, $this->path, $this->query, $this->key, $this->body, $this->id, $customer);
    }

    public function parameter(string $name): string
    {
        parse_str($this->query, $parameters);
        $value = $parameters[$name] ?? '';

        return \is_string($value) ? $value : '';
    }
}
