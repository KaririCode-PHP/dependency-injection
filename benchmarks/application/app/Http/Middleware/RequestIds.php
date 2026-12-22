<?php

declare(strict_types=1);

namespace Shop\Http\Middleware;

use Shop\Http\Middleware;
use Shop\Http\Request;
use Shop\Http\Response;
use Shop\Log\Logger;

final readonly class RequestIds implements Middleware
{
    public function __construct(
        private Logger $logger,
    ) {}

    public function process(Request $request, \Closure $next): Response
    {
        $id = $request->id !== '' ? $request->id : bin2hex(random_bytes(8));
        $response = $next($request)->with('X-Request-Id', $id);
        $this->logger->log('info', "{$request->method} {$request->path}", ['status' => $response->status, 'request' => $id]);

        return $response;
    }
}
