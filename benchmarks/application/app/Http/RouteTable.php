<?php

declare(strict_types=1);

namespace Shop\Http;

use Shop\Order\PlaceOrder;
use Shop\Page\ListProducts;
use Shop\Page\RequestQuote;
use Shop\Page\ShowProduct;

final readonly class RouteTable
{
    /** @return array<string, array<string, class-string<Controller>>> Method => pattern => controller. */
    public function routes(): array
    {
        return [
            'GET' => ['~^/products/(\d+)$~' => ShowProduct::class, '~^/products()$~' => ListProducts::class],
            'POST' => ['~^/quotes()$~' => RequestQuote::class, '~^/orders()$~' => PlaceOrder::class],
        ];
    }
}
