<?php

declare(strict_types=1);

namespace Shop\Page;

use Shop\Catalog\Catalog;
use Shop\Catalog\Product;
use Shop\Http\Controller;
use Shop\Http\Request;
use Shop\Http\RequestContext;
use Shop\Http\Response;
use Shop\Http\ResponseBuilder;
use Shop\Pricing\PriceRules;
use Shop\Text\MoneyFormatter;

final readonly class ListProducts implements Controller
{
    public function __construct(
        private Catalog $catalog,
        private PriceRules $rules,
        private MoneyFormatter $money,
        private ResponseBuilder $response,
        private RequestContext $context,
    ) {}

    public function __invoke(Request $request, string $argument): Response
    {
        $customer = $this->context->customer();

        return $this->response->with('products', array_map(fn(Product $product): array => [
            'id' => $product->id,
            'name' => $product->name,
            'price' => $this->money->format($this->rules->price($product->cents, $customer)),
        ], $this->catalog->inCategory($request->parameter('category'))))->build();
    }
}
