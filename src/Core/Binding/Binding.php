<?php

declare(strict_types=1);

namespace KaririCode\DependencyInjection\Core\Binding;

use KaririCode\DependencyInjection\Exception\BindingException;

/**
 * Immutable definition of a service: what builds it, how long it lives and
 * which tags it carries.
 *
 * Preconditions: checked in the constructor, so an invalid binding never
 * reaches the resolver — non-empty id and concrete; a class concrete is
 * instantiable; a string concrete never equals its own id unless it is a
 * class; Scoped needs a scope name and other scopes refuse one; lazy needs a
 * class name.
 *
 * Thread-safety: immutable value object; share freely.
 *
 * Side effects: none; transformations return new instances.
 *
 * Example:
 *
 *     $binding = new Binding(LoggerInterface::class, FileLogger::class)->asSingleton();
 *
 * References: ARFA 1.3 P1; Spec V4.3.3 §5.2 (value object), E-040 (no hooks in
 * readonly classes, so derived data is a query method); ADR-003.
 *
 * @since 4.0.0
 *
 * @api
 */
final readonly class Binding
{
    public ConcreteKind $kind;

    /** @var list<string> */
    public array $tags;

    /**
     * @param \Closure|object|string $concrete Class name, alias id, factory closure or instance.
     * @param list<string>           $tags
     */
    public function __construct(
        public string $id,
        public object|string $concrete,
        public Scope $scope = Scope::Transient,
        public ?string $scopeName = null,
        public bool $lazy = false,
        array $tags = [],
    ) {
        if ('' === $id) {
            throw BindingException::invalidConcrete($id, 'service id must not be empty');
        }

        $this->kind = $this->classify($id, $concrete);
        $this->tags = array_values(array_unique($tags));

        if (Scope::Scoped === $scope && (null === $scopeName || '' === $scopeName)) {
            throw BindingException::invalidScope($id, 'scoped bindings require a scope name');
        }

        if (Scope::Scoped !== $scope && null !== $scopeName) {
            throw BindingException::invalidScope($id, "scope name '{$scopeName}' is only valid for scoped bindings");
        }

        if ($lazy && ConcreteKind::ClassName !== $this->kind) {
            throw BindingException::invalidConcrete($id, 'lazy bindings require a class name');
        }
    }

    // ── Immutable transformations ────────────────────────────────────────

    public function asSingleton(): self
    {
        return new self(id: $this->id, concrete: $this->concrete, scope: Scope::Singleton, scopeName: null, lazy: $this->lazy, tags: $this->tags);
    }

    public function asScoped(string $name): self
    {
        return new self(id: $this->id, concrete: $this->concrete, scope: Scope::Scoped, scopeName: $name, lazy: $this->lazy, tags: $this->tags);
    }

    public function asTransient(): self
    {
        return new self(id: $this->id, concrete: $this->concrete, scope: Scope::Transient, scopeName: null, lazy: $this->lazy, tags: $this->tags);
    }

    public function asLazy(): self
    {
        return new self(id: $this->id, concrete: $this->concrete, scope: $this->scope, scopeName: $this->scopeName, lazy: true, tags: $this->tags);
    }

    public function withTags(string ...$tags): self
    {
        return new self(id: $this->id, concrete: $this->concrete, scope: $this->scope, scopeName: $this->scopeName, lazy: $this->lazy, tags: array_values($tags));
    }

    /**
     * Swaps the concrete while preserving scope, scope name and tags.
     * The lazy flag survives only when the new concrete is a class name.
     */
    public function withConcrete(object|string $concrete): self
    {
        $lazy = $this->lazy && \is_string($concrete) && class_exists($concrete);

        return new self(id: $this->id, concrete: $concrete, scope: $this->scope, scopeName: $this->scopeName, lazy: $lazy, tags: $this->tags);
    }

    // ── Diagnostics ──────────────────────────────────────────────────────

    public function concreteDescription(): string
    {
        $concrete = $this->concrete;

        return match ($this->kind) {
            ConcreteKind::Factory => 'factory',
            ConcreteKind::Instance => 'instance of ' . (\is_object($concrete) ? $concrete::class : '?'),
            ConcreteKind::ClassName => \is_string($concrete) ? $concrete : '?',
            ConcreteKind::Alias => 'alias of ' . (\is_string($concrete) ? $concrete : '?'),
        };
    }

    // ── Internals ────────────────────────────────────────────────────────

    private function classify(string $id, object|string $concrete): ConcreteKind
    {
        if ($concrete instanceof \Closure) {
            return ConcreteKind::Factory;
        }

        if (\is_object($concrete)) {
            return ConcreteKind::Instance;
        }

        if ('' === $concrete) {
            throw BindingException::invalidConcrete($id, 'concrete must not be an empty string');
        }

        if (class_exists($concrete)) {
            if (! new \ReflectionClass($concrete)->isInstantiable()) {
                throw BindingException::invalidConcrete($id, "'{$concrete}' is not instantiable");
            }

            return ConcreteKind::ClassName;
        }

        if ($concrete === $id) {
            throw BindingException::invalidConcrete($id, 'binding resolves to itself; bind a concrete class, factory or instance');
        }

        return ConcreteKind::Alias;
    }
}
