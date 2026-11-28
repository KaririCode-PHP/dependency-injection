<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

abstract class TreeNode
{
    /** @var list<self> */
    public array $children = [];

    public function attach(self $child): void
    {
        $this->children[] = $child;
    }
}
