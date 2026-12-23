<?php

declare(strict_types=1);

namespace Shop\Http\Middleware;

use Shop\Http\Middleware;
use Shop\Http\Request;
use Shop\Http\Response;
use Shop\Log\Logger;

final readonly class Errors implements Middleware
{
    public function __construct(
        private Logger $logger,
    ) {}

    public function process(Request $request, \Closure $next): Response
    {
        try {
            return $next($request);
        } catch (\RuntimeException $failure) {
            $this->logger->log('error', $failure->getMessage(), ['path' => $request->path]);

            return new Response(500, '{"message":"Internal error."}', ['Content-Type' => 'application/json']);
        }
    }
}
