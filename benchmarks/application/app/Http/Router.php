<?php

declare(strict_types=1);

namespace Shop\Http;

final readonly class Router
{
    public function __construct(
        private RouteTable $table,
    ) {}

    /** @return array{class-string<Controller>, string}|null */
    public function match(Request $request): ?array
    {
        foreach ($this->table->routes()[$request->method] ?? [] as $pattern => $controller) {
            if (preg_match($pattern, $request->path, $match) === 1) {
                return [$controller, $match[1]];
            }
        }

        return null;
    }
}
