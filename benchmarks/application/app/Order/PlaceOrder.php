<?php

declare(strict_types=1);

namespace Shop\Order;

use Shop\Event\EventDispatcher;
use Shop\Http\Controller;
use Shop\Http\Request;
use Shop\Http\RequestContext;
use Shop\Http\Response;
use Shop\Http\ResponseBuilder;
use Shop\Storage\Database;

final readonly class PlaceOrder implements Controller
{
    public function __construct(
        private Quotes $quotes,
        private Orders $orders,
        private Database $database,
        private EventDispatcher $events,
        private QuoteValidator $validator,
        private ResponseBuilder $response,
        private RequestContext $context,
    ) {}

    public function __invoke(Request $request, string $argument): Response
    {
        $quote = $this->quotes->of($this->validator->items($request->body), $this->validator);

        if ($this->validator->errors !== []) {
            return $this->response->status(422)->with('errors', $this->validator->errors)->build();
        }

        $order = $this->database->transaction(function () use ($quote): int {
            $order = $this->orders->place($this->context->customer(), $quote);
            $this->events->dispatch(new OrderPlaced($order, $this->context->customer(), $quote));

            return $order;
        });

        return $this->response->status(201)->with('order', $order)->money('total', $quote->total())->message('order.thanks')->build();
    }
}
