<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\NotFoundException;

/**
 * Reads from a call stack which services it was building. Resolving a
 * service then costs nothing for this: only a failure or an id that is
 * already under resolution asks.
 *
 * A service asked of the container has a resolve() on the stack. One that a
 * compiled service built directly has only the method generated for it, and
 * one written in place has only its lines in the method of another.
 *
 * Preconditions: none; frames that belong to another container are left out.
 *
 * Thread-safety: stateless; a Fiber has a stack of its own.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $stack = new ResolutionStack(\WeakReference::create($container), $definitions);
 *     $id = $stack->failed($exception) ?? $requested;
 *     $chain = $stack->cycle(debug_backtrace());
 *
 * References: ADR-004, ADR-013.
 *
 * @since 5.2.1
 *
 * @internal Used by Container.
 *
 * @phpstan-type Frame array{function: string, line?: int, file?: string, class?: class-string, type?: string, args?: list<mixed>, object?: object}
 */
final readonly class ResolutionStack
{
    /** The classes that find, build and decorate services. */
    private const string CORE = 'KaririCode\DependencyInjection\Core\\';

    /** @var array<array-key, string> Service id → the method of the generated class that builds it; empty for one generated before 5.2. */
    private array $methods;

    /** @var array<string, array-key> The same, method first. */
    private array $services;

    /** @var array<string, list<array{int, int, string}>> Method → first line, last line and id of what is built in it, in the order of the first lines. */
    private array $places;

    /** @var array<array-key, string> Service id → the bits of what it needs. */
    private array $needs;

    /**
     * The container is held weakly: it owns this object.
     *
     * @param \WeakReference<Container> $container
     */
    public function __construct(
        private \WeakReference $container,
        private ?CompiledDefinitions $compiled,
    ) {
        /** @var array{METHOD_MAP?: array<array-key, string>, AUTOWIRED_MAP?: array<array-key, string>, PLACES?: array<string, list<array{int, int, string}>>, IN_PLACE?: list<array{int, int, string}>, NEEDS?: array<array-key, string>} $constants what ContainerCompiler writes; reflection does not carry the type of a constant (E-077) */
        $constants = $compiled instanceof CompiledBindings ? new \ReflectionClass($compiled)->getConstants() : [];

        $this->methods = ($constants['METHOD_MAP'] ?? []) + ($constants['AUTOWIRED_MAP'] ?? []);
        $this->services = array_flip($this->methods);
        // 5.3.0 wrote one list for the whole class.
        $this->places = $constants['PLACES'] ?? ['' => $constants['IN_PLACE'] ?? []];
        $this->needs = $constants['NEEDS'] ?? [];
    }

    /**
     * @param list<Frame> $frames Of debug_backtrace(), the innermost first.
     *
     * @return list<string> The ids under construction, outermost first.
     */
    public function building(array $frames): array
    {
        $ids = [];
        $own = null;
        $called = [];

        foreach ($frames as $frame) {
            $asked = $this->askedOf($frame);
            $built = $this->builtBy($frame);

            if (null !== $built) {
                array_push($ids, ...array_reverse([$built, ...$this->inPlaceAbove($frame['function'], $called)]));
            } elseif (null !== $asked && $asked !== $own) {
                $ids[] = $asked;
            }

            // The service that was asked for has its own method on the stack as well.
            $own = null === $asked ? $built ?? $own : null;
            $called = $frame;
        }

        return array_reverse($ids);
    }

    /**
     * Each of these will hold the next one, for the container gives it: as an argument, to a decorator or through an
     * alias. Where a factory or a constructor asks by itself, the list begins after it.
     *
     * @param list<Frame> $frames Of debug_backtrace(), the innermost first.
     *
     * @return list<string> The ids under construction, outermost first.
     */
    public function linked(array $frames): array
    {
        $own = [];

        foreach ($frames as $frame) {
            $holders = $this->holdersIn($frame);

            if (null !== $holders || ! $this->isOwn($frame)) {
                return [...$holders ?? [], ...$this->building($own)];
            }

            $own[] = $frame;
        }

        return $this->building($own);
    }

    /**
     * @param list<Frame> $frames Of debug_backtrace(), the innermost first.
     *
     * @return list<string>|null The ids up to the first that repeats; null when none does.
     */
    public function cycle(array $frames): ?array
    {
        $chain = [];

        foreach ($this->building($frames) as $id) {
            $repeated = \in_array(needle: $id, haystack: $chain, strict: true);
            $chain[] = $id;

            if ($repeated) {
                return $chain;
            }
        }

        return null;
    }

    /**
     * A service that needs another one needs all that this one does, so $id
     * needs none of those under construction when each has a bit that it lacks.
     *
     * @param list<string> $building
     *
     * @return string|null The bits of the compiled ones under construction; null when $id may need one of them.
     */
    public function apart(string $id, array $building): ?string
    {
        $needed = $this->needs[$id] ?? '';
        $all = '';

        foreach ($building as $service) {
            $bits = $this->needs[$service] ?? '';

            // One that is not compiled has a mark.
            if ('' === $bits && ! isset($this->methods[$service])) {
                continue;
            }

            // Without a bit, nothing tells how the one that is asking came to the container.
            if ($bits === ($bits & $needed)) {
                return null;
            }

            $all |= $bits;
        }

        return $all;
    }

    /** The id of the innermost service that was being built when the exception was thrown; null when it was not a compiled one. */
    public function failed(\Throwable $exception): ?string
    {
        // The get() that did not find an id is in the trace too, before the service that asked for it.
        $lookups = $exception instanceof NotFoundException ? 2 : 1;
        $called = ['line' => $exception->getLine()];

        foreach ($exception->getTrace() as $frame) {
            ['class' => $class, 'function' => $function] = $frame + ['class' => '', 'function' => ''];

            $built = $this->compiled instanceof $class ? $this->serviceOf($function) : null;

            if (null !== $built) {
                return array_reverse($this->inPlaceAbove($function, $called))[0] ?? $built;
            }

            $called = $frame;

            if (Container::class === $class && 'get' === $function && 0 === --$lookups) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param Frame $frame
     *
     * @return string|null The id the container was asked for in this frame.
     */
    private function askedOf(array $frame): ?string
    {
        $id = $frame['args'][0] ?? null;

        return 'resolve' === $frame['function'] && $this->container->get() === ($frame['object'] ?? null) && \is_string($id) ? $id : null;
    }

    /**
     * @param Frame $frame
     *
     * @return list<string>|null Who holds the lazy service whose arguments the container resolves in this frame, and the service itself.
     */
    private function holdersIn(array $frame): ?array
    {
        $holders = $frame['args'][0] ?? null;

        return 'argumentsOf' === $frame['function'] && $this->container->get() === ($frame['object'] ?? null) && \is_array($holders)
            ? array_values(array_filter($holders, static fn(mixed $id): bool => \is_string($id)))
            : null;
    }

    /**
     * @param Frame $frame
     *
     * @return bool Whether the container is at work in this frame, and not a factory, a constructor or who uses a service.
     */
    private function isOwn(array $frame): bool
    {
        $class = $frame['class'] ?? '';

        return str_starts_with($class, self::CORE) || $this->compiled instanceof $class;
    }

    /**
     * Two containers may share one object of compiled definitions, so the context tells them apart.
     *
     * @param Frame $frame
     *
     * @return string|null The service that the generated method of this frame builds.
     */
    private function builtBy(array $frame): ?string
    {
        $context = $frame['args'][0] ?? null;

        return $this->compiled === ($frame['object'] ?? null) && $context instanceof ResolutionContext && $context->serves($this->container)
            ? $this->serviceOf($frame['function'])
            : null;
    }

    /**
     * @param array{function?: string, line?: int, args?: array<mixed>, ...} $called What the generated method had called; only a line when it failed itself.
     *
     * @return list<string> The services written in place that were under construction, outermost first.
     */
    private function inPlaceAbove(string $method, array $called): array
    {
        $ids = $this->inPlaceAt($method, $called['line'] ?? 0);
        $function = $called['function'] ?? '';
        $at = array_search(needle: $called['args'][0] ?? null, haystack: $ids, strict: true);

        // On the line where a service stands, an alias of it may stand as well, and the container is asked for it or
        // decorates it there. Asked for, it is not built there; decorated, it is, and what it stands for is ready. The
        // alias may also be the one that the method builds: it is not among them, and all of them are ready.
        return match (true) {
            'decorate' === $function || 'finish' === $function => \array_slice(array: $ids, offset: 0, length: false === $at ? 0 : $at + 1),
            false === $at => $ids,
            'get' === $function || 'offsetGet' === $function => \array_slice(array: $ids, offset: 0, length: $at),
            default => $ids,
        };
    }

    /** @return list<string> The services written in place in a method whose lines hold this one, outermost first. */
    private function inPlaceAt(string $method, int $line): array
    {
        $ids = [];

        foreach ($this->places[$method] ?? $this->places[''] ?? [] as [$first, $last, $id]) {
            if ($line < $first) {
                break;
            }

            if ($line <= $last) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** The service that a method of the generated class builds; null for its other methods. */
    private function serviceOf(string $method): ?string
    {
        return isset($this->services[$method]) ? (string) $this->services[$method] : null;
    }
}
