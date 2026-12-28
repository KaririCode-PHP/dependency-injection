<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Resolution;

use KaririCode\DependencyInjection\Core\Binding\ContextualBindingRegistry;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\ContainerException;
use KaririCode\DependencyInjection\Exception\NotFoundException;
use Psr\Container\ContainerInterface;

/**
 * Resolves arguments by reflection for constructors, decorators and
 * Container::call().
 *
 * Per parameter, first match wins: named override, #[Inject], contextual
 * binding, a class type the container has(), the default value, null when
 * nullable; otherwise ContainerException 3111. A variadic receives only an
 * explicit override. Constructor plans are cached per class.
 *
 * Preconditions: the container that is passed finds the cycles (3150).
 *
 * Thread-safety: the plan cache is per instance; Fibers may share it.
 *
 * Side effects: fills the plan cache; resolving a dependency may build it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Binding\ContextualBindingRegistry;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Core\Resolution\AutoWiringResolver;
 *
 * final class TaxTable {}
 * final class Checkout
 * {
 *     public function __construct(public TaxTable $taxes, public string $currency = 'BRL') {}
 * }
 *
 * $resolver = new AutoWiringResolver(new ContextualBindingRegistry());
 *
 * $arguments = $resolver->resolveParameters(Checkout::class, new Container());
 *
 * assert($arguments[0] instanceof TaxTable && $arguments[1] === 'BRL');
 * ```
 *
 * References: Fowler, "Inversion of Control Containers and the Dependency
 * Injection pattern" (2004); ADR-004.
 *
 * @since 4.0.0
 *
 * @api
 */
final class AutoWiringResolver
{
    /** @var array<string, list<ParameterPlan>> */
    private array $plans = [];

    /** @var list<string> */
    private array $stack = [];

    public function __construct(
        private readonly ContextualBindingRegistry $contextual,
    ) {}

    /**
     * @param array<string, mixed> $overrides Named parameter overrides.
     *
     * @return list<mixed>
     */
    public function resolveParameters(string $class, ContainerInterface $container, array $overrides = []): array
    {
        return $this->resolveArguments(plan: $this->constructorPlan($class), consumer: $class, container: $container, overrides: $overrides);
    }

    /**
     * @param list<ParameterPlan>  $plan
     * @param array<string, mixed> $overrides
     *
     * @return list<mixed>
     */
    public function resolveArguments(array $plan, string $consumer, ContainerInterface $container, array $overrides = []): array
    {
        $arguments = [];

        foreach ($plan as $parameter) {
            if ($parameter->variadic) {
                $values = $overrides[$parameter->name] ?? [];

                foreach (\is_array($values) ? $values : [$values] as $value) {
                    $arguments[] = $value;
                }

                break;
            }

            $arguments[] = \array_key_exists($parameter->name, $overrides)
                ? $overrides[$parameter->name]
                : $this->resolveParameter(parameter: $parameter, consumer: $consumer, container: $container);
        }

        return $arguments;
    }

    /** @return list<ParameterPlan> */
    public function constructorPlan(string $class): array
    {
        if (isset($this->plans[$class])) {
            return $this->plans[$class];
        }

        if (! class_exists($class)) {
            throw NotFoundException::serviceNotFound($class);
        }

        $reflector = new \ReflectionClass($class);

        if (! $reflector->isInstantiable()) {
            throw NotFoundException::notInstantiable($class);
        }

        return $this->plans[$class] = self::planOf($reflector->getConstructor());
    }

    /** @return list<ParameterPlan> */
    public static function planOf(?\ReflectionFunctionAbstract $function): array
    {
        if (! $function instanceof \ReflectionFunctionAbstract) {
            return [];
        }

        return array_map(ParameterPlan::of(...), $function->getParameters());
    }

    // ── Class-level cycle guard ──────────────────────────────────────────

    /**
     * @deprecated 5.2.0 Removed in 6.0.0: the container guards by id and by call stack, which tells a cycle from another Fiber's work (ADR-013).
     */
    public function beginResolving(string $class): void
    {
        if (\in_array(needle: $class, haystack: $this->stack, strict: true)) {
            throw CircularDependencyException::detected([...$this->stack, $class]);
        }

        $this->stack[] = $class;
    }

    /**
     * @deprecated 5.2.0 Removed in 6.0.0, with beginResolving() (ADR-013).
     */
    public function endResolving(string $class): void
    {
        if (end($this->stack) === $class) {
            array_pop($this->stack);
        }
    }

    // ── Internals ────────────────────────────────────────────────────────

    private function resolveParameter(ParameterPlan $parameter, string $consumer, ContainerInterface $container): mixed
    {
        if (null !== $parameter->injectId) {
            return $container->get($parameter->injectId);
        }

        if (null !== $parameter->classType) {
            $contextual = $this->contextual->find($consumer, $parameter->classType);

            if ($contextual instanceof \Closure) {
                return $contextual($container);
            }

            if (null !== $contextual) {
                return $container->get($contextual);
            }

            if ($container->has($parameter->classType)) {
                return $container->get($parameter->classType);
            }
        }

        if ($parameter->optional) {
            return $parameter->defaultValue();
        }

        if ($parameter->nullable) {
            return null;
        }

        throw ContainerException::parameterNotResolvable($consumer, $parameter->name);
    }
}
