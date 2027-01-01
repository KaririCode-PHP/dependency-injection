<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\ResolutionContext;
use KaririCode\DependencyInjection\Core\Container;

/** What an application may put around the generated class: it knows the first contract only. */
final readonly class WrappedDefinitions implements CompiledDefinitions
{
    public function __construct(private CompiledDefinitions $generated) {}

    public function has(string $id): bool
    {
        return $this->generated->has($id);
    }

    public function resolve(string $id, ResolutionContext $context): mixed
    {
        return $this->generated->resolve($id, $context);
    }

    public function tagged(string $tag): array
    {
        return $this->generated->tagged($tag);
    }

    public function runtimeBindings(): array
    {
        return $this->generated->runtimeBindings();
    }

    public function runtimeContextualBindings(): array
    {
        return $this->generated->runtimeContextualBindings();
    }

    public function configure(Container $container): void
    {
        $this->generated->configure($container);
    }
}
