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
 *     $stack = new ResolutionStack($container, $definitions);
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
    public function __construct(
        private Container $container,
        private ?CompiledDefinitions $compiled,
    ) {}

    /**
     * @param list<Frame> $frames Of debug_backtrace(), the innermost first.
     *
     * @return list<string> The ids under construction, outermost first.
     */
    public function building(array $frames): array
    {
        $services = $this->servicesByMethod();
        $ids = [];
        $own = null;
        $called = [];

        foreach ($frames as $frame) {
            $asked = $this->askedOf($frame);
            $built = $this->isGenerated($frame) ? $services[$frame['function']] ?? null : null;

            if (null !== $built) {
                foreach (array_reverse($this->inPlaceAbove($called)) as $id) {
                    $ids[] = $id;
                }

                $ids[] = $built;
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

    /** The id of the innermost service that was being built when the exception was thrown; null when it was not a compiled one. */
    public function failed(\Throwable $exception): ?string
    {
        $services = $this->servicesByMethod();
        // The get() that did not find an id is in the trace too, before the service that asked for it.
        $lookups = $exception instanceof NotFoundException ? 2 : 1;
        $line = $exception->getLine();

        foreach ($exception->getTrace() as $frame) {
            ['class' => $class, 'function' => $function] = $frame + ['class' => '', 'function' => ''];

            if (isset($services[$function]) && $this->compiled instanceof $class) {
                return array_reverse($this->inPlaceAt($line))[0] ?? $services[$function];
            }

            $line = $frame['line'] ?? 0;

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

        return 'resolve' === $frame['function'] && $this->container === ($frame['object'] ?? null) && \is_string($id) ? $id : null;
    }

    /**
     * Two containers may share one object of compiled definitions, so the context tells them apart.
     *
     * @param Frame $frame
     */
    private function isGenerated(array $frame): bool
    {
        $context = $frame['args'][0] ?? null;

        return $this->compiled === ($frame['object'] ?? null) && $context instanceof ResolutionContext && $context->serves($this->container);
    }

    /**
     * @param Frame|array{} $called What the generated method had called.
     *
     * @return list<string> The services written in place that were under construction, outermost first.
     */
    private function inPlaceAbove(array $called): array
    {
        $ids = $this->inPlaceAt($called['line'] ?? 0);
        $last = array_pop($ids);
        $asked = \in_array(needle: $called['function'] ?? '', haystack: ['get', 'offsetGet'], strict: true) ? $called['args'][0] ?? null : null;

        // A service stands on the line where the container is asked for it: giving it is not building it there.
        return null === $last || $last === $asked ? $ids : [...$ids, $last];
    }

    /** @return list<string> The services written in place whose lines hold a line of the generated class, outermost first. */
    private function inPlaceAt(int $line): array
    {
        $places = $this->constants()['IN_PLACE'] ?? [];
        $ids = [];

        foreach (\is_array($places) ? $places : [] as $place) {
            [$first, $last, $id] = \is_array($place) ? $place : [0, 0, ''];

            if ($first <= $line && $line <= $last && \is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** @return array<string, mixed> The constants of the generated class. */
    private function constants(): array
    {
        return $this->compiled instanceof CompiledBindings ? new \ReflectionClass($this->compiled)->getConstants() : [];
    }

    /** @return array<string, string> Method of the generated class → service id; empty for one generated before 5.2. */
    private function servicesByMethod(): array
    {
        $constants = $this->constants();
        $services = [];

        foreach ([$constants['METHOD_MAP'] ?? [], $constants['AUTOWIRED_MAP'] ?? []] as $map) {
            foreach (\is_array($map) ? $map : [] as $id => $method) {
                $services[\is_string($method) ? $method : ''] = (string) $id;
            }
        }

        return $services;
    }
}
