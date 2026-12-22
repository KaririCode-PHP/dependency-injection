<?php

declare(strict_types=1);

namespace Shop\Http;

interface Middleware
{
    /** @param \Closure(Request): Response $next */
    public function process(Request $request, \Closure $next): Response;
}
