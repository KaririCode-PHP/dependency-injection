<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Integration;

use KaririCode\DependencyInjection\Attribute\Decorator;
use KaririCode\DependencyInjection\Attribute\Lazy;
use KaririCode\DependencyInjection\Attribute\Scoped;
use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\DependencyInjection\Attribute\Tagged;
use KaririCode\DependencyInjection\Attribute\Transient;
use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\AttributeException;

/**
 * Registers services declared with DI attributes, from class names or from
 * kariricode/class-discovery metadata (duck-typed: a public string `name` or
 * `className` property), so the discovery package stays optional.
 *
 * Preconditions: exactly one lifecycle attribute per class (3160); #[Lazy] and
 * #[Tagged] need one (3162); unknown classes are rejected (3161). #[Decorator]
 * registers even without a lifecycle attribute.
 *
 * Thread-safety: stateless; used during boot.
 *
 * Side effects: registers bindings and decorators on the container.
 *
 * Example:
 *
 *     new ClassDiscoveryBridge($container)->registerFromClassNames([FileLogger::class, CachingLogger::class]);
 *
 * References: Spec V4.3.3 §29 (optional ecosystem integration).
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class ClassDiscoveryBridge
{
    private const array LIFECYCLE_ATTRIBUTES = [Singleton::class, Scoped::class, Transient::class];

    public function __construct(
        private Container $container,
    ) {}

    /**
     * @param iterable<string|object> $classes Class names or discovery metadata objects.
     */
    public function registerFromMetadata(iterable $classes): void
    {
        foreach ($classes as $entry) {
            $class = $this->classNameOf($entry);

            if (null !== $class) {
                $this->registerClass($class);
            }
        }
    }

    /** @param list<string> $classNames */
    public function registerFromClassNames(array $classNames): void
    {
        foreach ($classNames as $class) {
            $this->registerClass($class);
        }
    }

    // ── Internals ────────────────────────────────────────────────────────

    private function registerClass(string $class): void
    {
        if (! class_exists($class)) {
            throw AttributeException::classNotFound($class);
        }

        $reflector = new \ReflectionClass($class);

        foreach ($reflector->getAttributes(Decorator::class) as $attribute) {
            $decorator = $attribute->newInstance();
            $this->container->decorate(serviceId: $decorator->decorates, decoratorClass: $reflector->getName(), priority: $decorator->priority);
        }

        $lifecycle = $this->lifecycleOf($reflector);

        if (null === $lifecycle) {
            $this->assertNoOrphans($reflector);

            return;
        }

        $this->registerLifecycle($reflector, $lifecycle);
    }

    /** @param \ReflectionClass<object> $reflector */
    private function lifecycleOf(\ReflectionClass $reflector): Singleton|Scoped|Transient|null
    {
        $declared = [];

        foreach (self::LIFECYCLE_ATTRIBUTES as $attribute) {
            foreach ($reflector->getAttributes($attribute) as $instance) {
                /** @var Singleton|Scoped|Transient $lifecycle the analysers do not carry the class of a loop over attribute names into newInstance() (E-077) */
                $lifecycle = $instance->newInstance();
                $declared[] = $lifecycle;
            }
        }

        if (\count($declared) > 1) {
            throw AttributeException::conflictingLifecycle(
                $reflector->getName(),
                array_map(static fn(object $attribute): string => $attribute::class, $declared),
            );
        }

        return $declared[0] ?? null;
    }

    /** @param \ReflectionClass<object> $reflector */
    private function registerLifecycle(\ReflectionClass $reflector, Singleton|Scoped|Transient $lifecycle): void
    {
        $name = $reflector->getName();
        $id = $lifecycle->id ?? $name;

        $this->container->register(new Binding(
            id: $id,
            concrete: $name,
            scope: match (true) {
                $lifecycle instanceof Singleton => Scope::Singleton,
                $lifecycle instanceof Scoped => Scope::Scoped,
                default => Scope::Transient,
            },
            scopeName: $lifecycle instanceof Scoped ? $lifecycle->scope : null,
            lazy: [] !== $reflector->getAttributes(Lazy::class),
            tags: array_map(
                static fn(\ReflectionAttribute $tagged): string => $tagged->newInstance()->tag,
                $reflector->getAttributes(Tagged::class),
            ),
        ));

        if ($id !== $name && ! class_exists($id) && ! interface_exists($id)) {
            $this->container->register(new Binding($name, $id));
        }
    }

    /** @param \ReflectionClass<object> $reflector */
    private function assertNoOrphans(\ReflectionClass $reflector): void
    {
        foreach ([Lazy::class => 'Lazy', Tagged::class => 'Tagged'] as $attribute => $label) {
            if ([] !== $reflector->getAttributes($attribute)) {
                throw AttributeException::missingLifecycle($reflector->getName(), $label);
            }
        }
    }

    private function classNameOf(string|object $entry): ?string
    {
        if (\is_string($entry)) {
            return $entry;
        }

        foreach (['name', 'className'] as $property) {
            $value = $entry->{$property} ?? null;

            if (\is_string($value)) {
                return $value;
            }
        }

        return null;
    }
}
