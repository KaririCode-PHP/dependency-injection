<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\DependencyInjection\Exception\AttributeException;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\CaptiveDependencyException;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\CompilationException;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
use KaririCode\DependencyInjection\Exception\DiCode;
use KaririCode\DependencyInjection\Exception\IncompleteDiscoveryException;
use KaririCode\DependencyInjection\Exception\IncompleteGraphException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Exception\ScopeException;
use KaririCode\DependencyInjection\Exception\UnnamedMetadataException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

/**
 * Error model of Spec V4.3.3 §8.4: codes from the registered range
 * 3100–3169, one contract family per exception, PSR-11 interfaces, and no
 * foreign message copied into ours (E-047).
 */
final class ExceptionHierarchyTest extends TestCase
{
    private const array FAMILIES = [Validation::class, NotFound::class, Configuration::class, Protocol::class, ContainerFailure::class, Runtime::class];

    private const array EXPECTED_FAMILY = [
        NotFoundException::class => NotFound::class,
        ContainerException::class => ContainerFailure::class,
        CaptiveDependencyException::class => ContainerFailure::class,
        CircularDependencyException::class => ContainerFailure::class,
        ScopeException::class => ContainerFailure::class,
        BindingException::class => Configuration::class,
        CompilationException::class => Configuration::class,
        AttributeException::class => Configuration::class,
        IncompleteDiscoveryException::class => Configuration::class,
        UnnamedMetadataException::class => Configuration::class,
        IncompleteGraphException::class => Configuration::class,
    ];

    #[Test]
    public function everyFactoryUsesAUniqueCodeInsideTheRegisteredRange(): void
    {
        $exceptions = $this->everyFactoryProduct();
        $classesByCode = [];

        foreach ($exceptions as $exception) {
            $classesByCode[(int) $exception->getCode()][$exception::class] = true;
        }

        self::assertGreaterThanOrEqual(24, \count($exceptions));
        // Several named constructors may state rules of one failure, one code (Specification 4.8.1 §8.4; ADR-010).
        self::assertSame([], array_keys(array_filter($classesByCode, static fn(array $classes): bool => \count($classes) > 1)), 'a code is shared by two classes');

        foreach ($exceptions as $exception) {
            self::assertInstanceOf(ExceptionInterface::class, $exception);
            self::assertInstanceOf(ContainerExceptionInterface::class, $exception);
            self::assertGreaterThanOrEqual(3100, $exception->getCode());
            self::assertLessThanOrEqual(3169, $exception->getCode());
            self::assertSame(DiCode::from((int) $exception->getCode()), self::errorCode($exception));
            self::assertStringStartsWith(\sprintf('[DI_%d] ', $exception->getCode()), $exception->getMessage());
        }

        self::assertCount(\count(DiCode::cases()), $classesByCode, 'every DiCode case is thrown by a factory');
    }

    #[Test]
    public function everyCodeSitsInTheBlockRegisteredForThePrefix(): void
    {
        $block = DiCode::block();

        self::assertSame('DI', DiCode::prefix());
        self::assertSame([3100, 3169], [$block->first, $block->last]);

        foreach (DiCode::cases() as $case) {
            self::assertTrue($block->contains($case->value), $case->name);
        }
    }

    #[Test]
    public function eachExceptionImplementsExactlyItsContractFamily(): void
    {
        foreach (self::EXPECTED_FAMILY as $class => $family) {
            $implemented = array_values(array_filter(
                self::FAMILIES,
                static fn(string $candidate): bool => new \ReflectionClass($class)->implementsInterface($candidate),
            ));

            self::assertSame([$family], $implemented, $class);
        }

        self::assertContains(NotFoundExceptionInterface::class, class_implements(NotFoundException::class));
        self::assertNotContains(NotFoundExceptionInterface::class, class_implements(ContainerException::class));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function foreignMessagesAreNotCopied(): void
    {
        $cause = new \RuntimeException('password=hunter2 for alice@example.com');

        foreach ([ContainerException::resolutionFailed('svc', $cause), ContainerException::factoryError('svc', $cause)] as $exception) {
            self::assertStringNotContainsString('hunter2', $exception->getMessage());
            self::assertStringContainsString(\RuntimeException::class, $exception->getMessage());
            self::assertSame($cause, $exception->getPrevious());
        }
    }

    #[Test]
    public function notFoundCarriesTheMissingId(): void
    {
        self::assertSame('logger', NotFoundException::serviceNotFound('logger')->serviceId);
        self::assertSame('Abstract\\Thing', NotFoundException::notInstantiable('Abstract\\Thing')->serviceId);
    }

    #[Test]
    public function exceptionsCanOnlyBeCreatedThroughFactories(): void
    {
        foreach (array_keys(self::EXPECTED_FAMILY) as $class) {
            self::assertTrue(new \ReflectionMethod($class, '__construct')->isPrivate(), $class);
            self::assertTrue(new \ReflectionClass($class)->implementsInterface(DependencyInjectionException::class), $class);
        }

        self::assertTrue(new \ReflectionClass(DependencyInjectionException::class)->isInterface());
    }

    /**
     * Invokes every public static factory of every exception class under
     * src/Exception, so a new factory cannot escape the checks above.
     *
     * @return list<DependencyInjectionException>
     */
    private function everyFactoryProduct(): array
    {
        $products = [];

        foreach (glob(\dirname(__DIR__, 3) . '/src/Exception/*.php') ?: [] as $file) {
            $class = 'KaririCode\\DependencyInjection\\Exception\\' . basename($file, '.php');
            self::assertTrue(class_exists($class) || interface_exists($class), $class);
            $reflector = new \ReflectionClass($class);

            if ($reflector->isAbstract() || $reflector->isInterface() || $reflector->isEnum()) {
                continue;
            }

            foreach ($reflector->getMethods(\ReflectionMethod::IS_STATIC) as $factory) {
                if (! $factory->isPublic() || $factory->getDeclaringClass()->getName() !== $class) {
                    continue;
                }

                $product = $factory->invokeArgs(null, array_map($this->sampleArgument(...), $factory->getParameters()));
                self::assertInstanceOf(DependencyInjectionException::class, $product);
                $products[] = $product;
            }
        }

        return $products;
    }

    private static function errorCode(\Throwable $exception): ?\KaririCode\Exception\ErrorCode
    {
        return match (true) {
            $exception instanceof \KaririCode\Exception\ConfigurationException,
            $exception instanceof \KaririCode\Exception\ContainerException,
            $exception instanceof \KaririCode\Exception\NotFoundException => $exception->errorCode,
            default => null,
        };
    }

    private function sampleArgument(\ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();
        $name = $type instanceof \ReflectionNamedType ? $type->getName() : 'string';

        return match ($name) {
            'array' => ['A', 'B'],
            NotFoundException::class => NotFoundException::serviceNotFound('dependency'),
            \Throwable::class => new \RuntimeException('cause'),
            \ParseError::class => new \ParseError('syntax error'),
            default => 'sample',
        };
    }
}
