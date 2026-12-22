<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\ConcreteKind;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Core\Resolution\AutoWiringResolver;
use KaririCode\DependencyInjection\Core\Resolution\ParameterPlan;
use KaririCode\DependencyInjection\Exception\CompilationException;

/**
 * Writes the methods that build the compiled services.
 *
 * In a direct context a service takes its dependencies from the array of
 * shared services, and builds the missing ones: in place, inside its own
 * method, or with a call to theirs. In an asking context it takes them from
 * the container. An argument that depends on run-time state (a contextual
 * factory, an object default) makes that one service fall back to auto-wiring.
 *
 * A service is written in place once, where the largest graph that needs it
 * builds it, and called from everywhere else, so the class grows by less than
 * its own size. A class that needs nothing is written wherever it is needed: a
 * call is as long. Each one stands on lines of its own, between two marks that
 * ContainerCompiler turns into the lines that ResolutionStack reads.
 *
 * Preconditions: GraphCheck passed, so methods that call each other end.
 *
 * Thread-safety: not shared; one object writes one class.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $services = new ServiceCode(source: $source, bindings: ['clock' => $clock], methods: ['clock' => 'service0'], graph: ['clock' => []]);
 *     $code = $services->all()['clock'];
 *
 * References: ADR-002, ADR-013, ADR-015.
 *
 * @since 5.2.0
 *
 * @internal Used by ContainerCompiler.
 */
final class ServiceCode
{
    /** A mark is this byte, "[" and the id as code, or "]", and the byte again: var_export() never writes it. */
    public const string MARK = "\0";

    /** How deep a method nests what it writes in place; what is below begins again in a method of its own. */
    private const int DEPTH = 16;

    /** @var array<string, true> The services written in place. */
    private array $written = [];

    /** @var array<string, string> Id → its method; empty while it is being written. */
    private array $code = [];

    /** @var array<string, float> */
    private array $sizes = [];

    /** @var array<string, bool> Class → whether building it runs code of its own. */
    private array $runsCode = [];

    /** @var array<string, bool> Id → whether building it may run code that is not generated. */
    private array $runs = [];

    /** @var array<string, int> The services that ask for something at run time, each with the number of its bit. */
    private array $askers = [];

    /** @var array<string, string> */
    private array $needs = [];

    /** The service being written, in its own method or in place. */
    private string $writing = '';

    // Of the method being written: how deep it is, how deep it may go, and where it finds the shared services.
    private int $level = 0;
    private int $deepest = 0;
    private string $shared = '$s';

    /** Whether the context is known to be direct at this point of the method: it was asked, and only generated code ran since. */
    private bool $direct = false;

    /** Whether other code may have run since the service being written was begun. */
    private bool $ran = false;

    /** Whether the arguments last written hold the container. */
    private bool $givesContainer = false;

    /**
     * @param array<string, Binding>      $bindings The compiled services by id.
     * @param array<string, string>       $methods  Id → method name.
     * @param array<string, list<string>> $graph    Id → the ids that building it asks for at once.
     */
    public function __construct(
        private readonly CompilationSource $source,
        private readonly array $bindings,
        private readonly array $methods,
        private readonly array $graph,
    ) {}

    /** @return array<string, string> Id → its method. */
    public function all(): array
    {
        $order = $this->bindings;
        uasort($order, fn(Binding $a, Binding $b): int => [$this->sizeOf($b->id), $a->id] <=> [$this->sizeOf($a->id), $b->id]);

        foreach ($order as $binding) {
            $this->write($binding);
        }

        return $this->code;
    }

    /**
     * What a service that asks at run time gets may ask the container in its
     * turn. A cycle closes when that needs the service that asked.
     *
     * @return array<string, string> Id → a bit for each service that asks at run time and that building this one builds, itself included; read after all().
     */
    public function needs(): array
    {
        $needs = [];

        foreach ($this->bindings as $binding) {
            $needs[$binding->id] = $this->bitsOf($binding->id);
        }

        return array_filter($needs, static fn(string $bits): bool => '' !== $bits);
    }

    private function bitsOf(string $id): string
    {
        if (! isset($this->needs[$id])) {
            $bits = isset($this->askers[$id]) ? self::bit($this->askers[$id]) : '';

            foreach ($this->graph[$id] ?? [] as $dependency) {
                $bits |= $this->bitsOf($dependency);
            }

            $this->needs[$id] = $bits;
        }

        return $this->needs[$id];
    }

    private static function bit(int $number): string
    {
        return str_repeat("\0", intdiv($number, 8)) . \chr(1 << $number % 8);
    }

    /** The arguments that tell the context who asks at run time. */
    private function asker(): string
    {
        $bit = self::bit($this->askers[$this->writing] ??= \count($this->askers));

        return ', ' . self::bytes($bit) . ', self::NEEDS';
    }

    public static function bytes(string $bits): string
    {
        return '"\x' . implode('\x', str_split(bin2hex($bits), 2)) . '"';
    }

    /** What building a service would build if nothing were shared: always more than any of its dependencies. */
    private function sizeOf(string $id): float
    {
        if (! isset($this->sizes[$id])) {
            $size = 1.0;

            foreach ($this->graph[$id] ?? [] as $dependency) {
                $size += $this->sizeOf($dependency);
            }

            $this->sizes[$id] = $size;
        }

        return $this->sizes[$id];
    }

    /**
     * A method is written when the first one that calls it is, so that
     * services are met in the order in which that graph builds them.
     */
    private function write(Binding $binding): void
    {
        if (isset($this->code[$binding->id])) {
            return;
        }

        $this->code[$binding->id] = '';
        $caller = [$this->level, $this->deepest, $this->shared, $this->direct, $this->ran, $this->writing];
        $this->code[$binding->id] = $this->method($binding);
        $this->runs[$binding->id] = $this->ran;
        [$this->level, $this->deepest, $this->shared, $this->direct, $this->ran, $this->writing] = $caller;
    }

    private function method(Binding $binding): string
    {
        $id = var_export($binding->id, true);
        $scoped = Scope::Scoped === $binding->scope;
        // The graph of a service that was written in place is there, and a decorated one is written twice.
        $called = isset($this->written[$binding->id]) || $this->source->decorators->has($binding->id);

        $this->level = 0;
        $this->deepest = $called || $scoped ? 0 : self::DEPTH;
        // A closure would copy the array that $s refers to.
        $this->shared = $scoped ? '$c->shared' : '$s';
        $this->direct = false;
        $this->begin($binding);

        $body = match ($binding->scope) {
            Scope::Transient => $this->transient($binding),
            Scope::Singleton => "return \$s[{$id}] = {$this->undecorated($binding)};",
            Scope::Scoped => 'return $c->scoped(' . var_export((string) $binding->scopeName, true) . ", {$id}, fn(): mixed => {$this->decorated($binding)});",
        };

        return "\n\n    /** @param ResolutionContext \$c */\n    private function {$this->methods[$binding->id]}(\$c, &\$s): mixed\n    {\n        {$body}\n    }";
    }

    // ── Decorators ───────────────────────────────────────────────────────
    //
    // The decorators known when compiling are written around the service. The container applies the others, and those
    // that code which ran while the service was being built added to them: from then on the context asks.

    /** A shared service: the container decorates the one it asked for. */
    private function undecorated(Binding $binding): string
    {
        $service = $this->build($binding);

        return $this->finished(binding: $binding, service: $service, asking: 'finish');
    }

    private function decorated(Binding $binding): string
    {
        $service = $this->build($binding);

        return $this->finished(binding: $binding, service: $service, asking: 'decorate');
    }

    private function transient(Binding $binding): string
    {
        return $this->source->decorators->has($binding->id)
            ? "return {$this->decorated($binding)};"
            : "\$service = {$this->build($binding)};\n\n        return \$c->direct ? \$service : \$c->decorate({$this->key($binding)}, \$service);";
    }

    /** @param string $asking What an asking context does with the service. */
    private function finished(Binding $binding, string $service, string $asking): string
    {
        $ran = $this->ran;
        $written = $this->chain($binding, $ran ? '$t' : $service);

        if (null === $written) {
            return "\$c->{$asking}({$this->key($binding)}, {$service})";
        }

        if ($ran) {
            return $this->unlessAsking(binding: $binding, service: $service, direct: $written, asking: $asking);
        }

        // Nothing ran that could add one, so the context is what it was before the service.
        $applied = 'finish' === $asking ? $service : "\$c->decorate({$this->key($binding)}, {$service})";

        return $written === $applied ? $service : "\$c->direct ? {$written} : {$applied}";
    }

    /**
     * One variable is enough for them all: each is read as soon as it is written.
     *
     * @param string $direct The code of what a direct context gives, around `$t`.
     */
    private function unlessAsking(Binding $binding, string $service, string $direct = '$t', string $asking = 'decorate'): string
    {
        return "(null !== (\$t = {$service}) && \$c->direct ? {$direct} : \$c->{$asking}({$this->key($binding)}, \$t))";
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

            $service = $this->construction(class: "\\{$decorator['class']}", arguments: $arguments, asks: $this->givesContainer && $this->runsCode($decorator['class']));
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
        $asks = $this->givesContainer;

        if (null === $arguments || $this->runsCode($concrete)) {
            $this->otherCodeRuns();
        }

        return null === $arguments ? "\$c->autowire({$class}::class{$this->asker()})" : $this->construction(class: $class, arguments: $arguments, asks: $asks && $this->runsCode($concrete));
    }

    private function otherCodeRuns(): void
    {
        $this->direct = false;
        $this->ran = true;
    }

    /** @param class-string $class */
    private function runsCode(string $class): bool
    {
        return $this->runsCode[$class] ??= new ConstructorBody(new \ReflectionClass($class))->runsCode();
    }

    /**
     * What an argument writes in place has its own lines, so that a line tells what was being built.
     *
     * @param list<string> $arguments
     * @param bool         $asks      Whether the constructor may ask the container it is given.
     */
    private function construction(string $class, array $arguments, bool $asks): string
    {
        $code = implode(', ', $arguments);

        if (str_contains($code, self::MARK)) {
            $margin = "\n" . str_repeat('    ', 2 + $this->level);
            $code = "{$margin}    " . implode(",{$margin}    ", $arguments) . ",{$margin}";
        }

        return $asks ? "\$c->construct({$class}::class, [{$code}]{$this->asker()})" : "new {$class}({$code})";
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
            $this->otherCodeRuns();

            return "{$this->shared}[{$key}] ?? \$c->get({$key}{$this->asker()})";
        }

        if ($this->direct || (Scope::Singleton === $binding->scope && ! $nullable)) {
            return $this->taken($binding);
        }

        $this->direct = true;
        $code = $this->taken($binding);
        $this->direct = false;

        return "(\$c->direct ? {$code} : \$c->get({$key}))";
    }

    /** The code that takes a compiled service: the shared one, or one that is built here, in place or with a call. */
    private function taken(Binding $binding): string
    {
        $place = $this->inPlace($binding);
        $build = $place ?? $this->call($binding);

        if (Scope::Singleton !== $binding->scope) {
            return $build;
        }

        return "{$this->shared}[{$this->key($binding)}] " . (null === $place ? '??' : '??=') . " {$build}";
    }

    private function call(Binding $binding): string
    {
        if (! isset($this->written[$binding->id])) {
            $this->write($binding);
        }

        $this->direct = false;
        $this->ran = $this->ran || ($this->runs[$binding->id] ?? true);

        return "\$this->{$this->methods[$binding->id]}(\$c, {$this->shared})";
    }

    // ── In place ─────────────────────────────────────────────────────────

    /** The construction of a dependency, to be written inside that of the service that needs it; null when a call is better. */
    private function inPlace(Binding $binding): ?string
    {
        $needsNothing = [] === ($this->graph[$binding->id] ?? []);
        $firstTime = ! isset($this->written[$binding->id]) && $this->level < $this->deepest;

        // What a scoped service needs is written in a closure, and a decorated one is written twice.
        if ((! $needsNothing && ! $firstTime) || '$s' !== $this->shared || Scope::Scoped === $binding->scope || $this->source->decorators->has($binding->id)) {
            return null;
        }

        return self::MARK . '[' . $this->key($binding) . self::MARK . $this->written($binding) . self::MARK . ']' . self::MARK;
    }

    private function written(Binding $binding): string
    {
        [$consumer, $ran] = [$this->writing, $this->begin($binding)];
        $this->written[$binding->id] = true;
        ++$this->level;
        $code = $this->build($binding);
        --$this->level;

        // As in a method of its own.
        if (Scope::Singleton === $binding->scope) {
            $code = $this->ran ? $this->unlessAsking(binding: $binding, service: $code, asking: 'finish') : $code;
        } elseif (! $this->direct) {
            $code = $this->unlessAsking(binding: $binding, service: $code);
        }

        $this->runs[$binding->id] = $this->ran;
        $this->ran = $this->ran || $ran;
        $this->writing = $consumer;

        return $code;
    }

    /** @return bool Whether other code may have run for the one that was being written. */
    private function begin(Binding $binding): bool
    {
        $ran = $this->ran;
        $this->ran = false;
        $this->writing = $binding->id;

        return $ran;
    }

    // ── Arguments ────────────────────────────────────────────────────────

    /**
     * @param class-string $class
     * @param string|null  $given The parameter that takes `$value`: a decorator's inner service.
     *
     * @return list<string>|null Null when one argument cannot be written as code.
     */
    private function arguments(string $class, ?string $given = null, string $value = ''): ?array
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

        $code = [];

        // The services are written only now that the whole call can be.
        foreach ($arguments as $argument) {
            $code[] = \is_string($argument) ? $argument : $this->service($argument[0], $argument[1]);
        }

        $this->givesContainer = array_any($arguments, static fn(string|array $argument): bool => \is_array($argument) && isset(Container::SELF[$argument[0]]));

        return $code;
    }

    /** @return string|array{string, bool}|null The code of a value, or the id of a service and whether null will do; null when it cannot be written. */
    private function argument(ParameterPlan $parameter, string $consumer): string|array|null
    {
        if (null !== $parameter->injectId) {
            return [$parameter->injectId, $parameter->nullable];
        }

        if (null !== $parameter->classType) {
            return $this->classArgument(parameter: $parameter, type: $parameter->classType, consumer: $consumer);
        }

        if ($parameter->optional) {
            return $this->exportDefault($parameter);
        }

        return $parameter->nullable ? 'null' : null;
    }

    /** @return string|array{string, bool}|null As argument(). */
    private function classArgument(ParameterPlan $parameter, string $type, string $consumer): string|array|null
    {
        $contextual = $this->source->contextual->find($consumer, $type);

        if ($contextual instanceof \Closure) {
            return null;
        }

        if (null !== $contextual) {
            return [$contextual, $parameter->nullable];
        }

        if (isset($this->methods[$type]) || (! $parameter->optional && ! $parameter->nullable)) {
            return [$type, $parameter->nullable];
        }

        $this->otherCodeRuns();
        $fallback = $parameter->optional ? $this->exportDefault($parameter) : 'null';
        $id = var_export($type, true);

        return null === $fallback ? null : "(\$c->has({$id}) ? \$c->get({$id}{$this->asker()}) : {$fallback})";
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
