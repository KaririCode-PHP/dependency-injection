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
 * compiled service built directly has only the method generated for it.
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
        $asked = null;

        foreach (array_reverse($frames) as $frame) {
            $id = $this->askedOf($frame);

            if (null !== $id) {
                $ids[] = $asked = $id;

                continue;
            }

            $id = $this->isGenerated($frame) ? $services[$frame['function']] ?? null : null;

            // The service that was asked for has its own method on the stack as well.
            if (null !== $id && $id !== $asked) {
                $ids[] = $id;
            }

            $asked = null === $id ? $asked : null;
        }

        return $ids;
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

        foreach ($exception->getTrace() as $frame) {
            ['class' => $class, 'function' => $function] = $frame + ['class' => '', 'function' => ''];

            if (isset($services[$function]) && $this->compiled instanceof $class) {
                return $services[$function];
            }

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

    /** @return array<string, string> Method of the generated class → service id; empty for one generated before 5.2. */
    private function servicesByMethod(): array
    {
        if (! $this->compiled instanceof CompiledBindings) {
            return [];
        }

        $constants = new \ReflectionClass($this->compiled)->getConstants();
        $services = [];

        foreach ([$constants['METHOD_MAP'] ?? [], $constants['AUTOWIRED_MAP'] ?? []] as $map) {
            foreach (\is_array($map) ? $map : [] as $id => $method) {
                $services[\is_string($method) ? $method : ''] = (string) $id;
            }
        }

        return $services;
    }
}
