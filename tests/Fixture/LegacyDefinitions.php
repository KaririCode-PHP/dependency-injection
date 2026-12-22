<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Tests\Fixture;

use KaririCode\DependencyInjection\Core\Compiler\CompiledDefinitions;
use KaririCode\DependencyInjection\Core\Compiler\ResolutionContext;
use KaririCode\DependencyInjection\Core\Container;

/** The shape of a class that 5.1 generated, which an application may still have on disk after an update. */
final class LegacyDefinitions implements CompiledDefinitions
{
    public function has(string $id): bool
    {
        return LoggerInterface::class === $id || ReadonlyReport::class === $id;
    }

    public function resolve(string $id, ResolutionContext $context): mixed
    {
        if (LoggerInterface::class === $id) {
            return $context->singleton($id, static fn(): mixed => $context->decorate($id, new FileLogger()));
        }

        $logger = $context->get(LoggerInterface::class);

        return $context->decorate($id, new ReadonlyReport($logger instanceof LoggerInterface ? $logger : new FileLogger()));
    }

    public function tagged(string $tag): array
    {
        return [];
    }

    public function runtimeBindings(): array
    {
        return [];
    }

    public function runtimeContextualBindings(): array
    {
        return [];
    }

    public function configure(Container $container): void
    {
        $container->decorate(LoggerInterface::class, CachingLogger::class);
    }
}
