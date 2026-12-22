<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\ConcreteKind;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Resolution\AutoWiringResolver;
use KaririCode\DependencyInjection\Core\Resolution\ParameterPlan;
use KaririCode\DependencyInjection\Exception\CompilationException;

/**
 * Writes the method that builds one compiled service.
 *
 * In a direct context a service takes its dependencies from the array of
 * shared services, and builds the missing ones by calling their methods. In an
 * asking context it takes them from the container. An argument that depends on run-time state (a
 * contextual factory, an object default) makes that one service fall back to
 * auto-wiring.
 *
 * Preconditions: GraphCheck passed, so methods that call each other end.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $services = new ServiceCode(source: $source, bindings: ['clock' => $clockBinding], methods: ['clock' => 'service0']);
 *     $code = $services->method($clockBinding);
 *
 * References: ADR-002, ADR-013.
 *
 * @since 5.2.0
 *
 * @internal Used by ContainerCompiler.
 */
final readonly class ServiceCode
{
    /**
     * @param array<string, Binding> $bindings The compiled services by id.
     * @param array<string, string>  $methods  Id → method name.
     */
    public function __construct(
        private CompilationSource $source,
        private array $bindings,
        private array $methods,
    ) {}

    public function method(Binding $binding): string
    {
        $id = var_export($binding->id, true);

        $body = match ($binding->scope) {
            Scope::Transient => $this->transient($binding),
            Scope::Singleton => "return \$c->shared[{$id}] = {$this->undecorated($binding)};",
            Scope::Scoped => 'return $c->scoped(' . var_export((string) $binding->scopeName, true) . ", {$id}, fn(): mixed => {$this->decorated($binding)});",
        };

        return "\n\n    /** @param ResolutionContext \$c */\n    private function {$this->methods[$binding->id]}(\$c): mixed\n    {\n        {$body}\n    }";
    }

    // ── Decorators ───────────────────────────────────────────────────────

    /** An asking context applies the decorators when it keeps the service. */
    private function undecorated(Binding $binding): string
    {
        $service = $this->build($binding);
        $written = $this->chain($binding, $service);

        return null === $written ? "\$c->direct ? \$c->decorate({$this->key($binding)}, {$service}) : {$service}" : $this->either($written, $service);
    }

    private function decorated(Binding $binding): string
    {
        $service = $this->build($binding);
        $applied = "\$c->decorate({$this->key($binding)}, {$service})";

        return $this->either($this->chain($binding, $service) ?? $applied, $applied);
    }

    private function transient(Binding $binding): string
    {
        return $this->source->decorators->has($binding->id)
            ? "return {$this->decorated($binding)};"
            : "\$service = {$this->build($binding)};\n\n        return \$c->direct ? \$service : \$c->decorate({$this->key($binding)}, \$service);";
    }

    private function either(string $direct, string $asking): string
    {
        return $direct === $asking ? $direct : "\$c->direct ? {$direct} : {$asking}";
    }

    private function key(Binding $binding): string
    {
        return var_export($binding->id, true);
    }

    /** The service inside the decorators known when compiling; null when the container has to apply them. */
    private function chain(Binding $binding, string $service): ?string
    {
        $chain = $this->source->decorators->chainFor($binding->id);

        // An alias may give a value that is not an object, which nothing decorates.
        if ([] !== $chain && ConcreteKind::Alias === $binding->kind) {
            return null;
        }

        foreach ($chain as $decorator) {
            $arguments = $this->arguments(class: $decorator['class'], given: $decorator['parameter'], value: $service);

            if (null === $arguments) {
                return null;
            }

            $service = "new \\{$decorator['class']}({$arguments})";
        }

        return $service;
    }

    // ── Construction ─────────────────────────────────────────────────────

    private function build(Binding $binding): string
    {
        $concrete = $binding->concrete;

        if (ConcreteKind::Alias === $binding->kind && \is_string($concrete)) {
            return $this->service($concrete, true);
        }

        if (! \is_string($concrete) || ! class_exists($concrete)) {
            throw CompilationException::bindingNotCompilable($binding->id);
        }

        $class = '\\' . new \ReflectionClass($concrete)->getName();

        if ($binding->lazy) {
            return "\$c->lazy({$class}::class)";
        }

        $arguments = $this->arguments($concrete);

        return null === $arguments ? "\$c->autowire({$class}::class)" : "new {$class}({$arguments})";
    }

    /**
     * The code that takes a dependency. A null from the container is only
     * told from a missing service where the parameter accepts one.
     */
    private function service(string $id, bool $nullable = false): string
    {
        $key = var_export($id, true);
        $binding = $this->bindings[$id] ?? null;

        if (null === $binding) {
            return "\$c->shared[{$key}] ?? \$c->get({$key})";
        }

        $build = "\$this->{$this->methods[$id]}(\$c)";

        return match (true) {
            Scope::Singleton !== $binding->scope => "(\$c->direct ? {$build} : \$c->get({$key}))",
            $nullable => "(\$c->direct ? \$c->shared[{$key}] ?? {$build} : \$c->get({$key}))",
            default => "\$c->shared[{$key}] ?? {$build}",
        };
    }

    // ── Arguments ────────────────────────────────────────────────────────

    /**
     * @param class-string $class
     * @param string|null  $given The parameter that takes `$value`: a decorator's inner service.
     *
     * @return string|null Null when one argument cannot be written as code.
     */
    private function arguments(string $class, ?string $given = null, string $value = ''): ?string
    {
        $arguments = [];

        foreach (AutoWiringResolver::planOf(new \ReflectionClass($class)->getConstructor()) as $parameter) {
            if ($parameter->variadic) {
                break;
            }

            $argument = $parameter->name === $given ? $value : $this->argument($parameter, $class);

            if (null === $argument) {
                return null;
            }

            $arguments[] = $argument;
        }

        return implode(', ', $arguments);
    }

    private function argument(ParameterPlan $parameter, string $consumer): ?string
    {
        if (null !== $parameter->injectId) {
            return $this->service($parameter->injectId, $parameter->nullable);
        }

        if (null !== $parameter->classType) {
            return $this->classArgument(parameter: $parameter, type: $parameter->classType, consumer: $consumer);
        }

        if ($parameter->optional) {
            return $this->exportDefault($parameter);
        }

        return $parameter->nullable ? 'null' : null;
    }

    private function classArgument(ParameterPlan $parameter, string $type, string $consumer): ?string
    {
        $contextual = $this->source->contextual->find($consumer, $type);

        if ($contextual instanceof \Closure) {
            return null;
        }

        if (null !== $contextual) {
            return $this->service($contextual, $parameter->nullable);
        }

        if (isset($this->methods[$type]) || (! $parameter->optional && ! $parameter->nullable)) {
            return $this->service($type, $parameter->nullable);
        }

        $fallback = $parameter->optional ? $this->exportDefault($parameter) : 'null';
        $id = var_export($type, true);

        return null === $fallback ? null : "(\$c->has({$id}) ? \$c->get({$id}) : {$fallback})";
    }

    // ── Default values ───────────────────────────────────────────────────

    private function exportDefault(ParameterPlan $parameter): ?string
    {
        $reflection = $parameter->reflection;

        if ($reflection->isDefaultValueConstant()) {
            return $this->exportConstant($reflection);
        }

        return $this->exportValue($reflection->getDefaultValue());
    }

    private function exportConstant(\ReflectionParameter $reflection): ?string
    {
        $name = $reflection->getDefaultValueConstantName() ?? '';
        $separator = strpos($name, '::');

        if (false === $separator) {
            $global = substr((string) strrchr('\\' . $name, '\\'), 1);

            return match (true) {
                '' === $name => null,
                \defined($name) => '\\' . ltrim($name, '\\'),
                \defined($global) => '\\' . $global,
                default => null,
            };
        }

        $scope = substr(string: $name, offset: 0, length: $separator);
        $constant = substr($name, $separator + 2);
        $declaring = $reflection->getDeclaringClass();

        $class = match (strtolower($scope)) {
            'self' => $declaring?->getName(),
            'parent' => ($declaring?->getParentClass() ?: null)?->getName(),
            default => $scope,
        };

        // A private or protected constant cannot be named outside its class.
        return \defined("{$class}::{$constant}") ? "\\{$class}::{$constant}" : $this->exportValue($reflection->getDefaultValue());
    }

    private function exportValue(mixed $value): ?string
    {
        if (null === $value || \is_scalar($value)) {
            return var_export($value, true);
        }

        if ($value instanceof \UnitEnum) {
            return '\\' . $value::class . '::' . $value->name;
        }

        if (! \is_array($value)) {
            return null;
        }

        $items = [];

        foreach ($value as $key => $item) {
            $exported = $this->exportValue($item);

            if (null === $exported) {
                return null;
            }

            $items[] = var_export($key, true) . ' => ' . $exported;
        }

        return '[' . implode(', ', $items) . ']';
    }
}
