<?php

declare(strict_types=1);

namespace Shop\Http\Middleware;

use Shop\Http\Middleware;
use Shop\Http\Request;
use Shop\Http\Response;

final readonly class SecurityHeaders implements Middleware
{
    public function process(Request $request, \Closure $next): Response
    {
        return $next($request)->with('X-Content-Type-Options', 'nosniff')->with('Cache-Control', 'no-store');
    }
}
