<?php

declare(strict_types=1);

namespace Shop\Time;

interface Clock
{
    public function now(): \DateTimeImmutable;
}
