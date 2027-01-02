<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Binding;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\BindingRegistry;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BindingRegistryTest extends TestCase
{
    private BindingRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new BindingRegistry();
    }

    #[Test]
    public function storesAndReadsBindings(): void
    {
        $binding = new Binding('logger', FileLogger::class);
        $this->registry->set($binding);

        self::assertTrue($this->registry->has('logger'));
        self::assertSame($binding, $this->registry->find('logger'));
        self::assertNull($this->registry->find('missing'));
        self::assertSame(1, $this->registry->count());
        self::assertSame(['logger' => $binding], $this->registry->all());
    }

    #[Test]
    public function refusesSilentOverwrite(): void
    {
        $this->registry->set(new Binding('logger', FileLogger::class));

        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3100);

        $this->registry->set(new Binding('logger', CustomLogger::class));
    }

    #[Test]
    public function replaceOverridesAndReindexesTags(): void
    {
        $this->registry->set(new Binding('logger', FileLogger::class, tags: ['old']));
        $this->registry->replace(new Binding('logger', CustomLogger::class, tags: ['new']));

        self::assertSame(CustomLogger::class, $this->registry->find('logger')?->concrete);
        self::assertSame([], $this->registry->tagged('old'));
        self::assertSame(['logger'], $this->registry->tagged('new'));
        self::assertSame(['new'], $this->registry->allTags());
    }

    #[Test]
    public function taggedKeepsRegistrationOrder(): void
    {
        $this->registry->set(new Binding('b', FileLogger::class, tags: ['group']));
        $this->registry->set(new Binding('a', FileLogger::class, tags: ['group']));

        self::assertSame(['b', 'a'], $this->registry->tagged('group'));
    }

    #[Test]
    public function replaceKeepsThePlaceInTheTagsThatTheBindingStillHas(): void
    {
        $this->registry->set(new Binding('first', FileLogger::class, tags: ['group', 'old']));
        $this->registry->set(new Binding('second', FileLogger::class, tags: ['group', 'new']));
        $this->registry->replace(new Binding('first', CustomLogger::class, tags: ['new', 'group']));

        self::assertSame(['first', 'second'], $this->registry->tagged('group'));
        self::assertSame(['second', 'first'], $this->registry->tagged('new'));
        self::assertSame([], $this->registry->tagged('old'));
    }

    #[Test]
    public function removeDropsBindingAndTagEntries(): void
    {
        $this->registry->set(new Binding('logger', FileLogger::class, tags: ['group']));
        $this->registry->remove('logger');

        self::assertFalse($this->registry->has('logger'));
        self::assertSame([], $this->registry->tagged('group'));
    }

    #[Test]
    public function freezeBlocksEveryWrite(): void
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
