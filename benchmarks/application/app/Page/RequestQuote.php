<?php

declare(strict_types=1);

namespace Shop\Page;

use Shop\Http\Controller;
use Shop\Http\Request;
use Shop\Http\Response;
use Shop\Http\ResponseBuilder;
use Shop\Order\Quotes;
use Shop\Order\QuoteValidator;

final readonly class RequestQuote implements Controller
{
    public function __construct(
        private Quotes $quotes,
        private QuoteValidator $validator,
        private ResponseBuilder $response,
    ) {}

    public function __invoke(Request $request, string $argument): Response
    {
        $quote = $this->quotes->of($this->validator->items($request->body), $this->validator);

        if ($this->validator->errors !== []) {
            return $this->response->status(422)->with('errors', $this->validator->errors)->build();
        }

        return $this->response
            ->with('items', \count($quote->lines))
            ->money('goods', $quote->goods)
            ->money('shipping', $quote->shipping)
            ->money('taxes', $quote->taxes)
            ->money('total', $quote->total())
            ->build();
    }
}
