<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Resolution;

use KaririCode\DependencyInjection\Core\Binding\ContextualBindingRegistry;
use KaririCode\DependencyInjection\Core\Binding\DecoratorRegistry;
use KaririCode\DependencyInjection\Core\Lazy\LazyFactory;
use Psr\Container\ContainerInterface;

/**
 * Builds objects for the container and for compiled services: constructor
 * arguments, lazy ghosts and decorators.
 *
 * Preconditions: built by Container, which owns caching and cycle detection
 * and is passed to each call, so that the two do not hold each other.
 *
 * Thread-safety: holds no state of a build, so several Fibers may build at
 * once.
 *
 * Side effects: runs constructors, and asks the container for what they
 * need.
 *
 * Example:
 *
 *     $mailer = $builder->build(SmtpMailer::class, $container);
 *
 * References: ADR-002, ADR-013.
 *
 * @since 5.2.0
 *
 * @internal Shared by Container and ResolutionContext.
 */
final class InstanceBuilder
{
    // Each is created when something needs it: a compiled container seldom does (ADR-015).

    /** Null while nothing was decorated, which the container asks before each service it gives. */
    public private(set) ?DecoratorRegistry $decorators = null;
    private ?ContextualBindingRegistry $contextual = null;
    private ?AutoWiringResolver $resolver = null;
    private ?LazyFactory $lazyFactory = null;

    public function contextual(): ContextualBindingRegistry
    {
        return $this->contextual ??= new ContextualBindingRegistry();
    }

    public function decorators(): DecoratorRegistry
    {
        return $this->decorators ??= new DecoratorRegistry();
    }

    public function resolver(): AutoWiringResolver
    {
        return $this->resolver ??= new AutoWiringResolver($this->contextual());
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $overrides
     */
    public function build(string $class, ContainerInterface $container, array $overrides = []): object
    {
        /** @psalm-suppress MixedMethodCall Psalm cannot type the constructor of a class known only as a class-string; building any class is the container's job (E-077) */
        return new $class(...($this->resolver ?? $this->resolver())->resolveParameters(class: $class, container: $container, overrides: $overrides));
    }

    /**
     * @param class-string                    $class
     * @param (\Closure(): list<mixed>)|null $arguments Evaluated when the service is first used; null for what the constructor declares.
     */
    public function lazy(string $class, ContainerInterface $container, ?\Closure $arguments = null): object
    {
        $this->lazyFactory ??= new LazyFactory();

        return $this->lazyFactory->lazyConstruct($class, $arguments ?? fn(): array => $this->resolver()->resolveParameters($class, $container));
    }

    public function decorate(string $id, mixed $instance, ContainerInterface $container): mixed
    {
        if (null === $this->decorators || ! \is_object($instance) || ! $this->decorators->has($id)) {
            return $instance;
        }

        foreach ($this->decorators->chainFor($id) as $decorator) {
            $instance = $this->build(class: $decorator['class'], container: $container, overrides: [$decorator['parameter'] => $instance]);
        }

        return $instance;
    }
}
