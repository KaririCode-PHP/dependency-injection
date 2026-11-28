<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixtures;

final class LeafNode extends TreeNode
{
    public ?TreeNode $adoptedBy = null;

    public function adopt(parent $node): void
    {
        $this->adoptedBy = $node;
    }
}
