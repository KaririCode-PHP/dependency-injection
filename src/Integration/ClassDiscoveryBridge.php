<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Integration;

use KaririCode\ClassDiscovery\Contract\DiscoveryResult;
use KaririCode\DependencyInjection\Attribute\Decorator;
use KaririCode\DependencyInjection\Attribute\Lazy;
use KaririCode\DependencyInjection\Attribute\Scoped;
use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\DependencyInjection\Attribute\Tagged;
use KaririCode\DependencyInjection\Attribute\Transient;
use KaririCode\DependencyInjection\Core\Binding\Binding;
use KaririCode\DependencyInjection\Core\Binding\BindingRegistry;
use KaririCode\DependencyInjection\Core\Binding\DecoratorRegistry;
use KaririCode\DependencyInjection\Core\Binding\Scope;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Exception\AttributeException;
use KaririCode\DependencyInjection\Exception\BindingException;
use KaririCode\DependencyInjection\Exception\IncompleteDiscoveryException;
use KaririCode\DependencyInjection\Exception\UnnamedMetadataException;

/**
 * Registers services declared with DI attributes: from the result of a
 * kariricode/class-discovery scan, from class names, or from the metadata of
 * any other scanner (a public string `name` or `className` property). The
 * discovery package stays optional: PHP loads the type of its result only
 * when registerFromDiscovery() is called.
 *
 * Preconditions: every entry names a type (3163) that exists (3161). A type
 * without DI attributes registers nothing, so the result of a whole scan,
 * interfaces and traits included, is a valid batch. A service has one
 * lifecycle attribute (3160), which #[Lazy] and #[Tagged] need (3162), and is
 * instantiable (3101); its id is free in the container and in the batch
 * (3100). #[Decorator] registers even without a lifecycle attribute, and the
 * batch lists its class once (3106).
 *
 * Thread-safety: stateless; used during boot.
 *
 * Side effects: registers bindings and decorators on the container, all of a
 * batch or none: the batch is checked whole before the container changes.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Attribute\Singleton;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\DependencyInjection\Integration\ClassDiscoveryBridge;
 *
 * #[Singleton]
 * final class PriceCalculator {}
 *
 * $container = new Container();
 * $scanned = [(object) ['className' => PriceCalculator::class]];   // from any scanner
 * (new ClassDiscoveryBridge($container))->registerFromMetadata($scanned);
 *
 * assert($container->get(PriceCalculator::class) === $container->get(PriceCalculator::class));
 * ```
 *
 * References: Spec V4.3.3 §29 (optional ecosystem integration); ADR-011.
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class ClassDiscoveryBridge
{
    /**
     * The class attributes read here. A scan filtered by them returns every
     * class this bridge registers, and no other class is loaded (ADR-011).
     *
     * @since 5.2.0
     */
    public const array ATTRIBUTES = [...self::LIFECYCLE_ATTRIBUTES, Decorator::class, Lazy::class, Tagged::class];

    private const array LIFECYCLE_ATTRIBUTES = [Singleton::class, Scoped::class, Transient::class];

    public function __construct(
        private Container $container,
    ) {}

    /**
     * Registers what a scan of kariricode/class-discovery found. A scan that
     * failed on a file may have missed a service, so it is refused; to accept
     * it as it is, give its getClasses() to registerFromMetadata().
     *
     * @since 5.2.0
     *
     * @throws IncompleteDiscoveryException when the scan has errors
     * @throws AttributeException|BindingException when a class is refused; the container is unchanged
     */
    public function registerFromDiscovery(DiscoveryResult $found): void
    {
        $failed = array_keys($found->getErrors());

        if ([] !== $failed) {
            throw IncompleteDiscoveryException::failedOn($failed);
        }

        $this->registerFromClassNames(array_keys($found->getClasses()));
    }

    /**
     * @param iterable<string|object> $classes Class names or discovery metadata objects.
     *
     * @throws AttributeException|BindingException|UnnamedMetadataException when an entry is refused; the container is unchanged
     */
    public function registerFromMetadata(iterable $classes): void
    {
        $classNames = [];

        foreach ($classes as $entry) {
            $classNames[] = $this->classNameOf($entry);
        }

        $this->registerFromClassNames($classNames);
    }

    /**
     * @param list<string> $classNames
     *
     * @throws AttributeException|BindingException when a class is refused; the container is unchanged
     */
    public function registerFromClassNames(array $classNames): void
    {
        $bindings = new BindingRegistry();
        $decorators = [];

        foreach ($classNames as $class) {
            $reflector = $this->reflect($class);
            $name = $reflector->getName();
            $decorator = $this->decoratorOf($reflector);

            if ($decorator instanceof Decorator) {
                $decorators[$name] = isset($decorators[$name])
                    ? throw BindingException::decoratorListedTwice($name, $decorator->decorates)
                    : $decorator;
            }

            foreach ($this->bindingsOf($reflector) as $binding) {
                $this->assertRegistrable($binding->id);
                $bindings->set($binding);
            }
        }

        // The whole batch passed the checks of the calls below. Decorators go
        // first: a frozen container refuses the first one, before any change.
        foreach ($decorators as $class => $decorator) {
            $this->container->decorate(serviceId: $decorator->decorates, decoratorClass: $class, priority: $decorator->priority);
        }

        foreach ($bindings->all() as $binding) {
            $this->container->register($binding);
        }
    }

    // ── Internals ────────────────────────────────────────────────────────

    /** @return \ReflectionClass<object> */
    private function reflect(string $class): \ReflectionClass
    {
        if (! class_exists($class) && ! interface_exists($class) && ! trait_exists($class)) {
            throw AttributeException::classNotFound($class);
        }

        return new \ReflectionClass($class);
    }

    /** @param \ReflectionClass<object> $reflector */
    private function decoratorOf(\ReflectionClass $reflector): ?Decorator
    {
        $attribute = $reflector->getAttributes(Decorator::class)[0] ?? null;

        if (null === $attribute) {
            return null;
        }

        $decorator = $attribute->newInstance();
        // A registry of its own applies the rules of decorate() (3106) and leaves the container alone.
        new DecoratorRegistry()->register(serviceId: $decorator->decorates, decoratorClass: $reflector->getName());

        return $decorator;
    }

    /**
     * @param \ReflectionClass<object> $reflector
     *
     * @return list<Binding> The service, then its class name as an alias when the id is not a type.
     */
    private function bindingsOf(\ReflectionClass $reflector): array
    {
        $lifecycle = $this->lifecycleOf($reflector);

        if (null === $lifecycle) {
            $this->assertNoOrphans($reflector);

            return [];
        }

        $name = $reflector->getName();
        $id = $lifecycle->id ?? $name;

        // Binding reads the name of an interface or a trait as an alias, so it would accept one here.
        if (! $reflector->isInstantiable()) {
            throw BindingException::concreteNotInstantiable($id, $name);
        }

        $service = new Binding(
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
        );

        return class_exists($id) || interface_exists($id) ? [$service] : [$service, new Binding($name, $id)];
    }

    /** Asks what register() would refuse, before the container changes. */
    private function assertRegistrable(string $id): void
    {
        if ($this->container->bindings->isFrozen()) {
            throw BindingException::frozenContainer($id);
        }

        if ($this->container->bindings->has($id)) {
            throw BindingException::duplicateBinding($id);
        }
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
    private function assertNoOrphans(\ReflectionClass $reflector): void
    {
        foreach ([Lazy::class => 'Lazy', Tagged::class => 'Tagged'] as $attribute => $label) {
            if ([] !== $reflector->getAttributes($attribute)) {
                throw AttributeException::missingLifecycle($reflector->getName(), $label);
            }
        }
    }

    private function classNameOf(string|object $entry): string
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

        throw UnnamedMetadataException::ofType(get_debug_type($entry));
    }
}
