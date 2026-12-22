<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Compiler;

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\NotFoundException;

/**
 * Finds which compiled service a failure came from. Services built directly
 * pass through no get() of their own, so the trace is what tells them apart.
 *
 * Preconditions: the exception reached the outermost Container::get().
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $id = new FailureOrigin($definitions)->of($exception) ?? $requested;
 *
 * References: ADR-004, ADR-013.
 *
 * @since 5.2.0
 *
 * @internal Used by Container.
 */
final readonly class FailureOrigin
{
    public function __construct(
        private CompiledDefinitions $compiled,
    ) {}

    /** The id of the innermost service under construction; null when no compiled one was. */
    public function of(\Throwable $exception): ?string
    {
        $services = $this->servicesByMethod();
        // The get() that did not find an id is in the trace too, before the service that asked for it.
        $lookups = $exception instanceof NotFoundException ? 2 : 1;

        foreach ($exception->getTrace() as $frame) {
            ['class' => $class, 'function' => $function] = $frame + ['class' => '', 'function' => ''];

            if ($this->compiled::class === $class && isset($services[$function])) {
                return $services[$function];
            }

            if (Container::class === $class && 'get' === $function && 0 === --$lookups) {
                return null;
            }
        }

        return null;
    }

    /** @return array<string, string> Method of the compiled class → service id. */
    private function servicesByMethod(): array
    {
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
