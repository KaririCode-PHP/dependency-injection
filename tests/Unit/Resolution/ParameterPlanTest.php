<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Resolution;

use KaririCode\DependencyInjection\Resolution\ParameterPlan;
use KaririCode\DependencyInjection\Tests\Fixtures\LeafNode;
use KaririCode\DependencyInjection\Tests\Fixtures\ServiceWithInject;
use KaririCode\DependencyInjection\Tests\Fixtures\TreeNode;
use PHPUnit\Framework\TestCase;

final class ParameterPlanTest extends TestCase
{
    public function testSelfAndParentTypesResolveToTheDeclaringHierarchy(): void
    {
        $self = ParameterPlan::of(new \ReflectionParameter([TreeNode::class, 'attach'], 0));
        $parent = ParameterPlan::of(new \ReflectionParameter([LeafNode::class, 'adopt'], 0));

        self::assertSame(TreeNode::class, $self->classType);
        self::assertSame(TreeNode::class, $parent->classType);
    }

    public function testInjectAttributeAndBuiltinTypesAreCaptured(): void
    {
        $constructor = new \ReflectionMethod(ServiceWithInject::class, '__construct');
        [$cache, $name] = array_map(ParameterPlan::of(...), $constructor->getParameters());

        self::assertSame('cache.redis', $cache->injectId);
        self::assertSame('app.name', $name->injectId);
        self::assertNull($name->classType);
        self::assertFalse($name->optional);
        self::assertFalse($name->variadic);
    }
}
