<?php

declare(strict_types=1);

namespace Shop\Http;

final readonly class Kernel
{
    public function __construct(
        private Pipeline $pipeline,
        private Router $router,
        private Locator $locator,
    ) {}

    public function handle(Request $request): Response
    {
        return $this->pipeline->handle($request, function (Request $request): Response {
            $match = $this->router->match($request);

            if (null === $match) {
                return new Response(404, '{}');
            }

            $this->locator->get(RequestContext::class)->enter($request);

            return $this->locator->get($match[0])($request, $match[1]);
        });
    }
}
