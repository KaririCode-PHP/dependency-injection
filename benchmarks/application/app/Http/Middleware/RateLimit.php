<?php

declare(strict_types=1);

namespace Shop\Http\Middleware;

use Shop\Http\Middleware;
use Shop\Http\Request;
use Shop\Http\Response;
use Shop\Settings;
use Shop\Storage\Cache;

final class RateLimit implements Middleware
{
    /** @var array<string, int> */
    private array $used = [];

    public function __construct(
        private readonly Cache $cache,
        private readonly Settings $settings,
    ) {}

    public function process(Request $request, \Closure $next): Response
    {
        $limit = $this->cache->remember("limit.{$request->key}", fn(): int => $this->settings->requestsPerMinute);
        $this->used[$request->key] = ($this->used[$request->key] ?? 0) + 1;

        return $this->used[$request->key] > $limit ? new Response(429, '{}') : $next($request)->with('X-RateLimit-Limit', (string) $limit);
    }
}
