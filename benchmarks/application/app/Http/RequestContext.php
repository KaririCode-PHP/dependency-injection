<?php

declare(strict_types=1);

namespace Shop\Http;

use Shop\Customer\Customer;

/** What is known of the request being served: one for each request. */
final class RequestContext
{
    private ?Request $request = null;

    public function enter(Request $request): void
    {
        $this->request = $request;
    }

    public function customer(): Customer
    {
        return $this->request->customer ?? throw new \RuntimeException('No customer is known yet.');
    }
}
