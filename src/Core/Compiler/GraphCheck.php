<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\ConcreteKind;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Resolution\AutoWiringResolver;
use KaririCode\DependencyInjection\Core\Resolution\ParameterPlan;
use KaririCode\DependencyInjection\Exception\CaptiveDependencyException;
use KaririCode\DependencyInjection\Exception\CircularDependencyException;
use KaririCode\DependencyInjection\Exception\IncompleteGraphException;

/**
 * Walks the services a compiled container will build and refuses the graph
 * that could only fail when one of them is requested: a cycle (3150), a
 * dependency that nothing provides (3134), or a service of a scope that a
 * shared one would keep (3122).
 *
 * Preconditions: the registries of the source are frozen. A dependency is
 * chosen by the rules of AutoWiringResolver, so the check and the running
 * container agree. A factory is opaque: what its closure asks for is not
 * seen. A lazy service builds nothing until it is used, so it ends a cycle;
 * its own dependencies are still checked.
 *
 * Thread-safety: one instance per run.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new GraphCheck($container->freeze())->run();
 *
 * References: ADR-012.
 *
 * @since 5.2.0
 *
 * @internal Run by ContainerCompiler.
 */
final class GraphCheck
{
    /** @var array<string, list<string>> The ids whose dependencies all passed, each with what building it asks for at once. */
    public private(set) array $graph = [];

    /** @var array<string, true> The ids being walked, root first. */
    private array $path = [];

    /** @var list<array{string, string}> The ids left to walk, each with the service that asks for it. */
    private array $pending = [];

    /** @var array<string, list<string>> Lazy service → what it asks for when it is used. */
    private array $later = [];

    /** @var array<string, true> The ids through which no shared service comes to one of a scope. */
    private array $harmless = [];

    public function __construct(
        private readonly CompilationSource $source,
    ) {}

    /** @return list<class-string> The classes without a binding that the bound services need. */
    public function run(): array
    {
        foreach ($this->source->bindings->all() as $binding) {
            $this->pending[] = [$binding->id, $binding->id];
        }

        // Lazy services add to the list while it is read.
        for ($next = 0; isset($this->pending[$next]); $next++) {
            [$id, $consumer] = $this->pending[$next];
            $this->walk($id, $consumer);
        }

        foreach ($this->source->bindings->all() as $binding) {
            if (Scope::Singleton === $binding->scope) {
                $this->refuseCaptive([$binding->id]);
            }
        }

        $unbound = [];

        foreach (array_map(\strval(...), array_keys($this->graph)) as $id) {
            if (class_exists($id) && ! $this->source->bindings->has($id) && ! \in_array(needle: $id, haystack: $this->source->provided, strict: true)) {
                $unbound[] = $id;
            }
        }

        return $unbound;
    }

    private function walk(string $id, string $consumer): void
    {
        if (isset($this->graph[$id])) {
            return;
        }

        if (isset($this->path[$id])) {
            throw CircularDependencyException::detected([...array_map(\strval(...), array_keys($this->path)), $id]);
        }

        if (! $this->source->resolves($id)) {
            throw IncompleteGraphException::missingService($id, $consumer);
        }

        $this->path[$id] = true;
        $dependencies = $this->dependenciesOf($id);

        foreach ($dependencies as $dependency) {
            $this->walk($dependency, $id);
        }

        unset($this->path[$id]);
        $this->graph[$id] = $dependencies;
    }

    /**
     * What is not shared lives as long as the one that holds it. Another shared service is checked by itself, and one
     * of a scope may hold what it likes.
     *
     * @param non-empty-list<string> $way From a shared service to the one whose dependencies are read.
     */
    private function refuseCaptive(array $way): void
    {
        $id = $way[\count($way) - 1];

        foreach ([...$this->graph[$id], ...$this->later[$id] ?? []] as $dependency) {
            $binding = $this->source->bindings->find($dependency);

            $scope = $binding instanceof Binding ? $binding->scope : Scope::Transient;

            if (Scope::Scoped === $scope) {
                throw CaptiveDependencyException::heldByShared([...$way, $dependency], (string) $binding?->scopeName);
            }

            if (Scope::Transient === $scope && ! isset($this->harmless[$dependency])) {
                $this->harmless[$dependency] = true;
                $this->refuseCaptive([...$way, $dependency]);
            }
        }
    }

    /** @return list<string> The ids that building this one asks for at once. */
    private function dependenciesOf(string $id): array
    {
        $binding = $this->source->bindings->find($id);

        if (! $binding instanceof Binding && \in_array(needle: $id, haystack: $this->source->provided, strict: true)) {
            return [];
        }

        $dependencies = $binding instanceof Binding ? $this->dependenciesOfBinding($binding) : $this->dependenciesOfClass($id, $id);

        foreach ($this->source->decorators->chainFor($id) as $decorator) {
            foreach ($this->dependenciesOfClass(id: $id, class: $decorator['class'], given: $decorator['parameter']) as $dependency) {
                $dependencies[] = $dependency;
            }
        }

        return $dependencies;
    }

    /** @return list<string> */
    private function dependenciesOfBinding(Binding $binding): array
    {
        if (! \is_string($binding->concrete)) {
            return [];
        }

        if (ConcreteKind::Alias === $binding->kind) {
            return [$binding->concrete];
        }

        $dependencies = $this->dependenciesOfClass($binding->id, $binding->concrete);

        if (! $binding->lazy) {
            return $dependencies;
        }

        $this->later[$binding->id] = $dependencies;

        foreach ($dependencies as $dependency) {
            $this->pending[] = [$dependency, $binding->id];
        }

        return [];
    }

    /** @return list<string> */
    private function dependenciesOfClass(string $id, string $class, ?string $given = null): array
    {
        $dependencies = [];

        foreach (class_exists($class) ? AutoWiringResolver::planOf(new \ReflectionClass($class)->getConstructor()) : [] as $parameter) {
            if ($parameter->variadic) {
                break;
            }

            $dependency = $parameter->name === $given ? null : $this->dependencyFor(parameter: $parameter, consumer: $class, id: $id);

            if (null !== $dependency) {
                $dependencies[] = $dependency;
            }
        }

        return $dependencies;
    }

    /** What AutoWiringResolver would ask the container for; null when the parameter takes a value of its own. */
    private function dependencyFor(ParameterPlan $parameter, string $consumer, string $id): ?string
    {
        if (null !== $parameter->injectId) {
            return $parameter->injectId;
        }

        if (null !== $parameter->classType) {
            $contextual = $this->source->contextual->find($consumer, $parameter->classType);

            if (null !== $contextual) {
                return \is_string($contextual) ? $contextual : null;
            }

            if ($this->source->resolves($parameter->classType)) {
                return $parameter->classType;
            }
        }

        if ($parameter->optional || $parameter->nullable) {
            return null;
        }

        throw IncompleteGraphException::missingArgument(id: $id, class: $consumer, parameter: $parameter->name);
    }
}
