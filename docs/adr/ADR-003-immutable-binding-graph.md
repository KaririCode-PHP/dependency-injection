# ADR-003: Immutable Binding Graph and Explicit Override Policy

## Status

Accepted — V4.0.0 (revised 2026-10-01 for Spec V4.3.3)

## Date

2026-03-01

## Context

ARFA 1.3 P1 asks that state transitions produce new immutable values. In a container, the risky state is the service graph: a binding silently overwritten by a second provider, or a definition changed after the graph was compiled, produces failures far from their cause.

The first V4.0 registry was documented as "append-only" but `set()` overwrote silently, and `freeze()` protected bindings only — contextual bindings and decorators stayed writable after compilation.

### Prior Art

- **Laravel / Symfony** — last registration wins; overrides are implicit.
- **Effective Java, Item 17** — minimise mutability; validate invariants at construction.

## Decision

- `Binding` is a `final readonly` Value Object whose constructor enforces every invariant (non-empty id, instantiable class concretes, no self-reference, scope/scope-name consistency, lazy only for classes). Transformations (`asSingleton()`, `withTags()`, `withConcrete()`…) return new instances.
- `BindingRegistry::set()` throws `BindingException` 3100 on an existing id; `Container::replace()` is the explicit override and keeps scope, scope name and tags while dropping cached instances.
- `Container::freeze()` seals bindings, contextual bindings **and** decorators, and returns the `CompilationSource` handed to the compiler. `instance()` remains writable: it holds runtime values, not graph definitions. Lookups use `find()`, which returns null for an unknown id (E-036).
- Public `readonly` properties are the data API; no `toArray()`/`jsonSerialize()` (E-001, E-004).

## Consequences

### Positive

- Conflicting registrations fail at bootstrap with the offending id.
- The compiled graph equals the resolved graph.
- Invalid bindings cannot reach the resolver.

### Negative

- Code relying on "last registration wins" must call `replace()`.
- Registration performs reflection for class concretes (bootstrap-only cost).

## References

- ARFA 1.3 §2 — P1 Immutable State Transformation
- KaririCode Spec V4.3.3 — §5.2 (value object), §9.3 (E-036); E-001, E-004
- Bloch, J. *Effective Java*, 3rd ed., Item 17
