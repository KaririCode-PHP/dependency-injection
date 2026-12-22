<?php

declare(strict_types=1);

namespace Shop\Http\Middleware;

use Shop\Customer\Customer;
use Shop\Customer\Customers;
use Shop\Http\Middleware;
use Shop\Http\Request;
use Shop\Http\Response;
use Shop\Http\ResponseBuilder;

final readonly class Authentication implements Middleware
{
    public function __construct(
        private Customers $customers,
        private ResponseBuilder $response,
    ) {}

    public function process(Request $request, \Closure $next): Response
    {
        $customer = $this->customers->byKey($request->key);

        return $customer instanceof Customer
            ? $next($request->from($customer))
            : $this->response->status(401)->message('unauthorized')->build();
    }
}
