<?php

declare(strict_types=1);

namespace Shop\Log;

interface Handler
{
    public function handle(string $line): void;
}
