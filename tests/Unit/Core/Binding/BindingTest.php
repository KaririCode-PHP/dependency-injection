<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Core\Binding;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\ConcreteKind;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Tests\Fixture\AbstractService;
use KaririCode\DependencyInjection\Tests\Fixture\CustomLogger;
use KaririCode\DependencyInjection\Tests\Fixture\FileLogger;
use KaririCode\DependencyInjection\Tests\Fixture\LoggerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BindingTest extends TestCase
{
    #[Test]
    public function classifiesTheConcreteOnce(): void
    {
        self::assertSame(ConcreteKind::ClassName, new Binding('a', FileLogger::class)->kind);
        self::assertSame(ConcreteKind::Alias, new Binding('b', LoggerInterface::class)->kind);
        self::assertSame(ConcreteKind::Factory, new Binding('c', static fn(): FileLogger => new FileLogger())->kind);
        self::assertSame(ConcreteKind::Instance, new Binding('d', new FileLogger())->kind);
    }

    #[Test]
    public function transformationsReturnNewInstances(): void
    {
        $original = new Binding('svc', FileLogger::class, tags: ['a']);
        $singleton = $original->asSingleton();
        $scoped = $original->asScoped('tenant');

        self::assertNotSame($original, $singleton);
        self::assertSame(Scope::Transient, $original->scope);
        self::assertSame(Scope::Singleton, $singleton->scope);
        self::assertSame(['a'], $singleton->tags);
        self::assertSame('tenant', $scoped->scopeName);
        self::assertNull($scoped->asTransient()->scopeName);
        self::assertTrue($original->asLazy()->lazy);
        self::assertFalse($original->lazy);
    }

    #[Test]
    public function withTagsDeduplicates(): void
    {
        $binding = new Binding('svc', FileLogger::class)->withTags('a', 'b', 'a');

        self::assertSame(['a', 'b'], $binding->tags);
    }

    #[Test]
    public function withConcreteKeepsScopeScopeNameAndTags(): void
    {
        $binding = new Binding('svc', FileLogger::class, Scope::Scoped, 'request', true, ['t'])
            ->withConcrete(CustomLogger::class);

        self::assertSame(Scope::Scoped, $binding->scope);
        self::assertSame('request', $binding->scopeName);
        self::assertSame(['t'], $binding->tags);
        self::assertTrue($binding->lazy);
        self::assertFalse($binding->withConcrete(static fn(): FileLogger => new FileLogger())->lazy);
    }

    #[Test]
    public function concreteDescription(): void
    {
        self::assertSame(FileLogger::class, new Binding('a', FileLogger::class)->concreteDescription());
        self::assertSame('alias of ' . LoggerInterface::class, new Binding('b', LoggerInterface::class)->concreteDescription());
        self::assertSame('factory', new Binding('c', static fn(): null => null)->concreteDescription());
        self::assertSame('instance of ' . FileLogger::class, new Binding('d', new FileLogger())->concreteDescription());
    }

    #[Test]
    public function rejectsEmptyId(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);
        $this->expectExceptionMessage('service id must not be empty');

        new Binding('', FileLogger::class);
    }

    #[Test]
    public function rejectsBindingThatResolvesToItself(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);
        $this->expectExceptionMessage('binding resolves to itself');

        new Binding(LoggerInterface::class, LoggerInterface::class);
    }

    #[Test]
    public function rejectsNonInstantiableClassConcrete(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);
        $this->expectExceptionMessage('is not instantiable');

        new Binding(LoggerInterface::class, AbstractService::class);
    }

    #[Test]
    public function scopedBindingRequiresScopeName(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3105);
        $this->expectExceptionMessage('scoped bindings require a scope name');

        new Binding('x', FileLogger::class, Scope::Scoped);
    }

    #[Test]
    public function scopeNameIsOnlyValidForScopedBindings(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3105);
        $this->expectExceptionMessage('is only valid for scoped bindings');

        new Binding('x', FileLogger::class, Scope::Singleton, 'request');
    }

    #[Test]
    public function lazyRequiresClassName(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);
        $this->expectExceptionMessage('lazy bindings require a class name');

        new Binding('x', LoggerInterface::class, lazy: true);
    }

    #[Test]
    public function scopeSharing(): void
    {
        self::assertFalse(Scope::Transient->isShared());
        self::assertTrue(Scope::Singleton->isShared());
        self::assertTrue(Scope::Scoped->isShared());
    }

    #[Test]
    public function emptyStringConcreteIsRejected(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);
        $this->expectExceptionMessage('concrete must not be an empty string');

        new Binding('service', '');
    }

    #[Test]
    public function equalBindingsRegisterTheSameServiceInTheSameWay(): void
    {
        $binding = new Binding('logger', FileLogger::class, tags: ['log']);

        self::assertTrue($binding->equals(new Binding('logger', FileLogger::class, tags: ['log'])));

        foreach ([
            new Binding('other', FileLogger::class, tags: ['log']),
            new Binding('logger', CustomLogger::class, tags: ['log']),
            new Binding('logger', FileLogger::class, tags: []),
            new Binding('logger', FileLogger::class, lazy: true, tags: ['log']),
            $binding->asSingleton(),
        ] as $other) {
            self::assertFalse($binding->equals($other));
        }
    }
}
