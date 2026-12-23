<?php

declare(strict_types=1);

namespace Shop\Http;

use Psr\Container\ContainerInterface;
use Shop\Http\Middleware\Authentication;
use Shop\Http\Middleware\Errors;
use Shop\Http\Middleware\RateLimit;
use Shop\Http\Middleware\RequestIds;
use Shop\Http\Middleware\SecurityHeaders;

/** Asks the container for its middlewares in its constructor, as applications that list them by name do. */
final readonly class Pipeline
{
    private const array MIDDLEWARES = [Errors::class, RequestIds::class, SecurityHeaders::class, Authentication::class, RateLimit::class];

    /** @var list<Middleware> */
    private array $middlewares;

    public function __construct(ContainerInterface $container)
    {
        $this->middlewares = array_map($container->get(...), self::MIDDLEWARES);
    }

    /** @param \Closure(Request): Response $last */
    public function handle(Request $request, \Closure $last): Response
    {
        $next = $last;

        foreach (array_reverse($this->middlewares) as $middleware) {
            $next = static fn(Request $request): Response => $middleware->process($request, $next);
        }

        return $next($request);
    }
}
