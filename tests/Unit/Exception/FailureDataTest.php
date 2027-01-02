<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Unit\Exception;

use KaririCode\DependencyInjection\Exception\AttributeException;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\CaptiveDependencyException;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\CompilationException;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Exception\IncompleteDiscoveryException;
use KaririCode\DependencyInjection\Exception\IncompleteGraphException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use KaririCode\DependencyInjection\Exception\ScopeException;
use KaririCode\DependencyInjection\Exception\UnnamedMetadataException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Specification 4.8.1 §8.4 (ADR-010): each named constructor states one
 * rule, and a handler reads typed data instead of parsing the message. The
 * deprecated constructors of 5.0.0 keep their messages until 6.0.0.
 */
final class FailureDataTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): \Throwable, int, string, array<string, mixed>}> */
    public static function rules(): iterable
    {
        yield from [
            'emptyId' => [static fn(): \Throwable => BindingException::emptyId(), 3101, '[DI_3101] Invalid concrete for \'\': service id must not be empty.', ['serviceId' => '']],
            'emptyConcrete' => [static fn(): \Throwable => BindingException::emptyConcrete('cache'), 3101, '[DI_3101] Invalid concrete for \'cache\': concrete must not be an empty string.', ['serviceId' => 'cache']],
            'concreteNotInstantiable' => [static fn(): \Throwable => BindingException::concreteNotInstantiable('cache', 'AbstractCache'), 3101, '[DI_3101] Invalid concrete for \'cache\': \'AbstractCache\' is not instantiable.', ['serviceId' => 'cache', 'concrete' => 'AbstractCache']],
            'selfBinding' => [static fn(): \Throwable => BindingException::selfBinding('cache'), 3101, '[DI_3101] Invalid concrete for \'cache\': binding resolves to itself; bind a concrete class, factory or instance.', ['serviceId' => 'cache']],
            'lazyNeedsClassName' => [static fn(): \Throwable => BindingException::lazyNeedsClassName('cache'), 3101, '[DI_3101] Invalid concrete for \'cache\': lazy bindings require a class name.', ['serviceId' => 'cache']],
            'lazyNeedsUserClass' => [static fn(): \Throwable => BindingException::lazyNeedsUserClass('cache'), 3101, '[DI_3101] Invalid concrete for \'cache\': lazy bindings require an instantiable user-defined class.', ['serviceId' => 'cache']],
            'notAStaticFactory' => [static fn(): \Throwable => BindingException::notAStaticFactory('cache', 'CacheFactory::make'), 3101, '[DI_3101] Invalid concrete for \'cache\': \'CacheFactory::make\' is not a callable static method.', ['serviceId' => 'cache', 'concrete' => 'CacheFactory::make']],
            'idNotInstantiable' => [static fn(): \Throwable => BindingException::idNotInstantiable('cache'), 3101, '[DI_3101] Invalid concrete for \'cache\': an id without concrete must be an instantiable class.', ['serviceId' => 'cache']],
            'overridesNeedAClassBinding' => [static fn(): \Throwable => BindingException::overridesNeedAClassBinding('cache'), 3101, '[DI_3101] Invalid concrete for \'cache\': make() needs a class binding; factories and instances take no constructor overrides.', ['serviceId' => 'cache']],
            'contextualBindingAfterFreeze' => [static fn(): \Throwable => BindingException::contextualBindingAfterFreeze('Mailer', 'Transport'), 3102, '[DI_3102] Cannot register \'Mailer → Transport\': the container is frozen.', ['serviceId' => 'Transport', 'consumer' => 'Mailer']],
            'decoratorAfterFreeze' => [static fn(): \Throwable => BindingException::decoratorAfterFreeze('LoggingCache', 'cache'), 3102, '[DI_3102] Cannot register \'decorator LoggingCache of cache\': the container is frozen.', ['serviceId' => 'cache', 'decorator' => 'LoggingCache']],
            'scopeNameMissing' => [static fn(): \Throwable => BindingException::scopeNameMissing('cache'), 3105, '[DI_3105] Invalid scope for \'cache\': scoped bindings require a scope name.', ['serviceId' => 'cache']],
            'scopeNameOnUnscoped' => [static fn(): \Throwable => BindingException::scopeNameOnUnscoped('cache', 'request'), 3105, '[DI_3105] Invalid scope for \'cache\': scope name \'request\' is only valid for scoped bindings.', ['serviceId' => 'cache', 'scope' => 'request']],
            'decoratorNotFound' => [static fn(): \Throwable => BindingException::decoratorNotFound('LoggingCache'), 3106, '[DI_3106] Invalid decorator \'LoggingCache\': class does not exist.', ['decorator' => 'LoggingCache']],
            'decoratorNotInstantiable' => [static fn(): \Throwable => BindingException::decoratorNotInstantiable('LoggingCache'), 3106, '[DI_3106] Invalid decorator \'LoggingCache\': class is not instantiable.', ['decorator' => 'LoggingCache']],
            'decoratorWithoutInner' => [static fn(): \Throwable => BindingException::decoratorWithoutInner('LoggingCache'), 3106, '[DI_3106] Invalid decorator \'LoggingCache\': the first constructor parameter must receive the decorated instance.', ['decorator' => 'LoggingCache']],
            'decoratorListedTwice' => [static fn(): \Throwable => BindingException::decoratorListedTwice('LoggingCache', 'cache'), 3106, '[DI_3106] Invalid decorator \'LoggingCache\': the batch lists it twice, which would wrap \'cache\' in it twice.', ['serviceId' => 'cache', 'decorator' => 'LoggingCache']],
            'tagWithoutBinding' => [static fn(): \Throwable => BindingException::tagWithoutBinding('cache'), 3107, '[DI_3107] Cannot tag \'cache\': no binding is registered for it.', ['serviceId' => 'cache', 'operation' => 'tag']],
            'parentNotADirectory' => [static fn(): \Throwable => CompilationException::parentNotADirectory('/build/c.php'), 3130, '[DI_3130] Cannot write compiled definitions to \'/build/c.php\': parent path exists and is not a directory.', ['path' => '/build/c.php']],
            'directoryNotCreated' => [static fn(): \Throwable => CompilationException::directoryNotCreated('/build/c.php'), 3130, '[DI_3130] Cannot write compiled definitions to \'/build/c.php\': cannot create directory.', ['path' => '/build/c.php']],
            'temporaryFileNotWritten' => [static fn(): \Throwable => CompilationException::temporaryFileNotWritten('/build/c.php'), 3130, '[DI_3130] Cannot write compiled definitions to \'/build/c.php\': cannot write temporary file.', ['path' => '/build/c.php']],
            'renameFailed' => [static fn(): \Throwable => CompilationException::renameFailed('/build/c.php'), 3130, '[DI_3130] Cannot write compiled definitions to \'/build/c.php\': atomic rename failed.', ['path' => '/build/c.php']],
            'bindingNotCompilable' => [static fn(): \Throwable => CompilationException::bindingNotCompilable('cache'), 3132, '[DI_3132] Cannot compile \'cache\': only class and alias bindings compile.', ['serviceId' => 'cache']],
            'conflictingLifecycle' => [static fn(): \Throwable => AttributeException::conflictingLifecycle('Cache', ['Singleton', 'Scoped']), 3160, '[DI_3160] \'Cache\' declares conflicting lifecycle attributes: Singleton, Scoped.', ['class' => 'Cache', 'attributes' => ['Singleton', 'Scoped']]],
            'classNotFound' => [static fn(): \Throwable => AttributeException::classNotFound('Cache'), 3161, '[DI_3161] Cannot register \'Cache\': class does not exist.', ['class' => 'Cache']],
            'missingLifecycle' => [static fn(): \Throwable => AttributeException::missingLifecycle('Cache', 'Provides'), 3162, '[DI_3162] \'Cache\' uses #[Provides] without #[Singleton], #[Scoped] or #[Transient].', ['class' => 'Cache', 'attribute' => 'Provides']],
            'failedOn' => [static fn(): \Throwable => IncompleteDiscoveryException::failedOn(['/src/A.php', '/src/B.php']), 3164, '[DI_3164] Cannot register a discovery with 2 failure(s): /src/A.php, /src/B.php.', ['failed' => ['/src/A.php', '/src/B.php']]],
            'ofType' => [static fn(): \Throwable => UnnamedMetadataException::ofType('stdClass'), 3163, '[DI_3163] Cannot register an entry of type \'stdClass\': it has no public string $name or $className.', ['type' => 'stdClass']],
            'missingService' => [static fn(): \Throwable => IncompleteGraphException::missingService('cache', 'report'), 3134, '[DI_3134] Cannot compile \'report\': it needs \'cache\', which nothing provides.', ['serviceId' => 'cache', 'consumer' => 'report']],
            'missingArgument' => [static fn(): \Throwable => IncompleteGraphException::missingArgument(id: 'mailer', class: 'SmtpMailer', parameter: 'dsn'), 3134, '[DI_3134] Cannot compile \'mailer\': nothing provides $dsn of SmtpMailer.', ['serviceId' => 'mailer', 'consumer' => 'SmtpMailer', 'parameter' => 'dsn']],
            'parameterNotResolvable' => [static fn(): \Throwable => ContainerException::parameterNotResolvable('Mailer', 'transport'), 3111, '[DI_3111] Cannot resolve parameter \'$transport\' of \'Mailer\'.', ['consumer' => 'Mailer', 'parameter' => 'transport']],
            'resolutionFailed' => [static fn(): \Throwable => ContainerException::resolutionFailed('cache', new \RuntimeException('secret')), 3112, '[DI_3112] Failed to resolve \'cache\': RuntimeException raised.', ['serviceId' => 'cache']],
            'factoryError' => [static fn(): \Throwable => ContainerException::factoryError('cache', new \LogicException('secret')), 3113, '[DI_3113] Factory for \'cache\' failed: LogicException raised.', ['serviceId' => 'cache']],
            'dependencyNotFound' => [static fn(): \Throwable => ContainerException::dependencyNotFound('Mailer', NotFoundException::serviceNotFound('Transport')), 3115, '[DI_3115] Cannot build \'Mailer\': dependency \'Transport\' not found.', ['serviceId' => 'Mailer']],
            'serviceNotFound' => [static fn(): \Throwable => NotFoundException::serviceNotFound('cache'), 3110, '[DI_3110] Service \'cache\' not found in the container.', ['serviceId' => 'cache']],
            'notInstantiable' => [static fn(): \Throwable => NotFoundException::notInstantiable('AbstractCache'), 3114, '[DI_3114] \'AbstractCache\' is an interface, abstract class or has a non-public constructor; bind it to a concrete implementation.', ['serviceId' => 'AbstractCache']],
            'notActive' => [static fn(): \Throwable => ScopeException::notActive('request'), 3120, '[DI_3120] Scope \'request\' is not active. Call beginScope(\'request\') first.', ['scope' => 'request']],
            'alreadyActive' => [static fn(): \Throwable => ScopeException::alreadyActive('request'), 3121, '[DI_3121] Scope \'request\' is already active.', ['scope' => 'request']],
            'heldByShared' => [static fn(): \Throwable => CaptiveDependencyException::heldByShared(['Cart', 'Prices', 'Customer'], 'request'), 3122, '[DI_3122] \'Cart\' is shared and would keep \'Customer\' after its scope \'request\' ends: Cart → Prices → Customer. Register \'Cart\' in that scope, or pass \'Customer\' to the method that uses it.', ['chain' => ['Cart', 'Prices', 'Customer'], 'scope' => 'request']],
            'detected' => [static fn(): \Throwable => CircularDependencyException::detected(['A', 'B', 'A']), 3150, '[DI_3150] Circular dependency detected: A → B → A.', ['chain' => ['A', 'B', 'A']]],
            'duplicateBinding' => [static fn(): \Throwable => BindingException::duplicateBinding('cache'), 3100, '[DI_3100] Service \'cache\' is already bound. Use replace() to override it explicitly.', ['serviceId' => 'cache']],
            'frozenContainer' => [static fn(): \Throwable => BindingException::frozenContainer('cache'), 3102, '[DI_3102] Cannot register \'cache\': the container is frozen.', ['serviceId' => 'cache']],
            'interfaceWithoutConcrete' => [static fn(): \Throwable => BindingException::interfaceWithoutConcrete('Cache'), 3103, '[DI_3103] \'Cache\' is not instantiable; bind it to a concrete class, factory or instance.', ['serviceId' => 'Cache']],
            'incompleteContextualBinding' => [static fn(): \Throwable => BindingException::incompleteContextualBinding(), 3104, '[DI_3104] Contextual binding requires the full when()->needs()->give() chain.', []],
            'invalidClassName' => [static fn(): \Throwable => CompilationException::invalidClassName('1Compiled'), 3131, '[DI_3131] \'1Compiled\' is not a valid PHP class or namespace name.', ['className' => '1Compiled']],
        ];
    }

    /** @return iterable<string, array{\Closure(): \Throwable, int, string, array<string, mixed>}> */
    public static function deprecatedConstructors(): iterable
    {
        yield from [
            'invalidConcrete' => [static fn(): \Throwable => BindingException::invalidConcrete('cache', 'a reason'), 3101, '[DI_3101] Invalid concrete for \'cache\': a reason.', ['serviceId' => 'cache']],
            'invalidScope' => [static fn(): \Throwable => BindingException::invalidScope('cache', 'a reason'), 3105, '[DI_3105] Invalid scope for \'cache\': a reason.', ['serviceId' => 'cache']],
            'invalidDecorator' => [static fn(): \Throwable => BindingException::invalidDecorator('LoggingCache', 'a reason'), 3106, '[DI_3106] Invalid decorator \'LoggingCache\': a reason.', ['decorator' => 'LoggingCache']],
            'notBound' => [static fn(): \Throwable => BindingException::notBound('cache', 'tag'), 3107, '[DI_3107] Cannot tag \'cache\': no binding is registered for it.', ['serviceId' => 'cache', 'operation' => 'tag']],
            'writeFailed' => [static fn(): \Throwable => CompilationException::writeFailed('/build/c.php', 'a reason'), 3130, '[DI_3130] Cannot write compiled definitions to \'/build/c.php\': a reason.', ['path' => '/build/c.php']],
            'unresolvableService' => [static fn(): \Throwable => CompilationException::unresolvableService('cache', 'a reason'), 3132, '[DI_3132] Cannot compile \'cache\': a reason.', ['serviceId' => 'cache']],
            'invalidGeneratedCode' => [static fn(): \Throwable => CompilationException::invalidGeneratedCode('a reason'), 3133, '[DI_3133] Generated code failed the syntax check: a reason.', []],
        ];
    }

    /**
     * @param \Closure(): \Throwable $build
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('rules')]
    public function eachRuleHasItsCodeItsMessageAndItsData(\Closure $build, int $code, string $message, array $data): void
    {
        $failure = $build();

        self::assertSame($code, $failure->getCode());
        self::assertSame($message, $failure->getMessage());
        self::assertSame($data, self::dataOf($failure));
    }

    /**
     * @param \Closure(): \Throwable $build
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('deprecatedConstructors')]
    public function aDeprecatedConstructorBuildsWhatItBuiltIn500(\Closure $build, int $code, string $message, array $data): void
    {
        $failure = $build();

        self::assertSame($code, $failure->getCode());
        self::assertSame($message, $failure->getMessage());
        self::assertSame($data, self::dataOf($failure));
    }

    #[Test]
    public function generatedCodeInvalidKeepsPhpsMessageOutOfItsOwn(): void
    {
        $error = new \ParseError('syntax error, unexpected token "}" near $secret');
        $failure = CompilationException::generatedCodeInvalid($error);

        self::assertSame(3133, $failure->getCode());
        self::assertSame(\sprintf('[DI_3133] Generated code failed the syntax check on line %d.', $error->getLine()), $failure->getMessage());
        self::assertSame($error->getLine(), $failure->generatedLine);
        self::assertSame($error, $failure->getPrevious());
    }

    #[Test]
    public function theReplacedConstructorsAreMarkedDeprecated(): void
    {
        $replaced = [
            BindingException::class => ['invalidConcrete', 'invalidScope', 'invalidDecorator', 'notBound'],
            CompilationException::class => ['writeFailed', 'unresolvableService', 'invalidGeneratedCode'],
        ];

        foreach ($replaced as $class => $methods) {
            foreach ($methods as $method) {
                self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Removed in 6\.0\.0/', (string) new \ReflectionMethod($class, $method)->getDocComment(), "{$class}::{$method}");
            }
        }
    }

    /** @return array<string, mixed> the public data that the class itself declares, unset entries left out */
    private static function dataOf(\Throwable $failure): array
    {
        $data = [];

        foreach (new \ReflectionObject($failure)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $value = $property->getValue($failure);

            if ($property->getDeclaringClass()->getName() === $failure::class && null !== $value && [] !== $value) {
                $data[$property->getName()] = $value;
            }
        }

        return $data;
    }
}
