<?php

declare(strict_types=1);

namespace Shop\Page;

use Shop\Catalog\Catalog;
use Shop\Catalog\Stock;
use Shop\Http\Controller;
use Shop\Http\Request;
use Shop\Http\RequestContext;
use Shop\Http\Response;
use Shop\Http\ResponseBuilder;
use Shop\Pricing\PriceRules;

final readonly class ShowProduct implements Controller
{
    public function __construct(
        private Catalog $catalog,
        private Stock $stock,
        private PriceRules $rules,
        private ResponseBuilder $response,
        private RequestContext $context,
    ) {}

    public function __invoke(Request $request, string $argument): Response
    {
        $product = $this->catalog->find((int) $argument);

        if (null === $product) {
            return $this->response->status(404)->message('not_found')->build();
        }

        return $this->response
            ->with('id', $product->id)
            ->with('name', $product->name)
            ->with('category', $product->category)
            ->money('price', $this->rules->price($product->cents, $this->context->customer()))
            ->with('available', $this->stock->available($product->id) > 0)
            ->build();
    }
}
