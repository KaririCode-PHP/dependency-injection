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
use PHPUnit\Framework\TestCase;

final class BindingTest extends TestCase
{
    public function testClassifiesTheConcreteOnce(): void
    {
        self::assertSame(ConcreteKind::ClassName, new Binding('a', FileLogger::class)->kind);
        self::assertSame(ConcreteKind::Alias, new Binding('b', LoggerInterface::class)->kind);
        self::assertSame(ConcreteKind::Factory, new Binding('c', static fn(): FileLogger => new FileLogger())->kind);
        self::assertSame(ConcreteKind::Instance, new Binding('d', new FileLogger())->kind);
    }

    public function testTransformationsReturnNewInstances(): void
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

    public function testWithTagsDeduplicates(): void
    {
        $binding = new Binding('svc', FileLogger::class)->withTags('a', 'b', 'a');

        self::assertSame(['a', 'b'], $binding->tags);
    }

    public function testWithConcreteKeepsScopeScopeNameAndTags(): void
    {
        $binding = new Binding('svc', FileLogger::class, Scope::Scoped, 'request', true, ['t'])
            ->withConcrete(CustomLogger::class);

        self::assertSame(Scope::Scoped, $binding->scope);
        self::assertSame('request', $binding->scopeName);
        self::assertSame(['t'], $binding->tags);
        self::assertTrue($binding->lazy);
        self::assertFalse($binding->withConcrete(static fn(): FileLogger => new FileLogger())->lazy);
    }

    public function testConcreteDescription(): void
    {
        self::assertSame(FileLogger::class, new Binding('a', FileLogger::class)->concreteDescription());
        self::assertSame('alias of ' . LoggerInterface::class, new Binding('b', LoggerInterface::class)->concreteDescription());
        self::assertSame('factory', new Binding('c', static fn(): null => null)->concreteDescription());
        self::assertSame('instance of ' . FileLogger::class, new Binding('d', new FileLogger())->concreteDescription());
    }

    public function testRejectsEmptyId(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);

        new Binding('', FileLogger::class);
    }

    public function testRejectsBindingThatResolvesToItself(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);

        new Binding(LoggerInterface::class, LoggerInterface::class);
    }

    public function testRejectsNonInstantiableClassConcrete(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);

        new Binding(LoggerInterface::class, AbstractService::class);
    }

    public function testScopedBindingRequiresScopeName(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3105);

        new Binding('x', FileLogger::class, Scope::Scoped);
    }

    public function testScopeNameIsOnlyValidForScopedBindings(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3105);

        new Binding('x', FileLogger::class, Scope::Singleton, 'request');
    }

    public function testLazyRequiresClassName(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);

        new Binding('x', LoggerInterface::class, lazy: true);
    }

    public function testScopeSharing(): void
    {
        self::assertFalse(Scope::Transient->isShared());
        self::assertTrue(Scope::Singleton->isShared());
        self::assertTrue(Scope::Scoped->isShared());
    }

    public function testEmptyStringConcreteIsRejected(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionCode(3101);

        new Binding('service', '');
    }
}
