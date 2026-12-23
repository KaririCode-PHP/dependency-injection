<?php

declare(strict_types=1);

namespace Shop\Storage;

interface Cache
{
    /**
     * @template T
     *
     * @param \Closure(): T $make
     *
     * @return T
     */
    public function remember(string $key, \Closure $make): mixed;
}
