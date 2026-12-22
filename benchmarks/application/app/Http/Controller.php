<?php

declare(strict_types=1);

namespace Shop\Http;

interface Controller
{
    public function __invoke(Request $request, string $argument): Response;
}
