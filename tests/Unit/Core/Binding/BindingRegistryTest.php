<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Binding;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\BindingRegistry;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use PHPUnit\Framework\TestCase;

final class BindingRegistryTest extends TestCase
{
    private BindingRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new BindingRegistry();
    }

    public function testStoresAndReadsBindings(): void
    {
        $binding = new Binding('logger', FileLogger::class);
        $this->registry->set($binding);

        self::assertTrue($this->registry->has('logger'));
        self::assertSame($binding, $this->registry->find('logger'));
        self::assertNull($this->registry->find('missing'));
        self::assertSame(1, $this->registry->count());
        self::assertSame(['logger' => $binding], $this->registry->all());
    }

    public function testRefusesSilentOverwrite(): void
    {
        $this->registry->set(new Binding('logger', FileLogger::class));

        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3100);

        $this->registry->set(new Binding('logger', CustomLogger::class));
    }

    public function testReplaceOverridesAndReindexesTags(): void
    {
        $this->registry->set(new Binding('logger', FileLogger::class, tags: ['old']));
        $this->registry->replace(new Binding('logger', CustomLogger::class, tags: ['new']));

        self::assertSame(CustomLogger::class, $this->registry->find('logger')?->concrete);
        self::assertSame([], $this->registry->tagged('old'));
        self::assertSame(['logger'], $this->registry->tagged('new'));
        self::assertSame(['new'], $this->registry->allTags());
    }

    public function testTaggedKeepsRegistrationOrder(): void
    {
        $this->registry->set(new Binding('b', FileLogger::class, tags: ['group']));
        $this->registry->set(new Binding('a', FileLogger::class, tags: ['group']));

        self::assertSame(['b', 'a'], $this->registry->tagged('group'));
    }

    public function testRemoveDropsBindingAndTagEntries(): void
    {
        $this->registry->set(new Binding('logger', FileLogger::class, tags: ['group']));
        $this->registry->remove('logger');

        self::assertFalse($this->registry->has('logger'));
        self::assertSame([], $this->registry->tagged('group'));
    }

    public function testFreezeBlocksEveryWrite(): void
    {
        $this->registry->set(new Binding('logger', FileLogger::class));
        $this->registry->freeze();
        self::assertTrue($this->registry->isFrozen());

        $writes = [
            fn() => $this->registry->set(new Binding('other', FileLogger::class)),
            fn() => $this->registry->replace(new Binding('logger', CustomLogger::class)),
            fn() => $this->registry->remove('logger'),
        ];

        foreach ($writes as $write) {
            try {
                $write();
                self::fail('Write on a frozen registry must throw.');
            } catch (BindingException $exception) {
                self::assertSame(3102, $exception->getCode());
            }
        }
    }
}
