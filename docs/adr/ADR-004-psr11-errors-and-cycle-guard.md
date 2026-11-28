# ADR-004: PSR-11 Error Semantics and a Unified Cycle Guard

## Status

Accepted — V4.0.0 (revised 2026-10-01: contract families, ADR-005; failure events, ADR-006; exception bases and codes, ADR-009, 2026-11-27)

## Date

2026-09-30

## Context

PSR-11 requires `get()` to throw `NotFoundExceptionInterface` for an unknown id and `has()` to be false whenever `get()` would do so. Its meta document admits that a `NotFoundExceptionInterface` may also mean "a dependency of the entry is missing", leaving callers to disambiguate with `has()`.

The first V4.0 container let dependency `NotFound` errors bubble, reported `has() === true` for abstract classes it could not build, and detected cycles only for auto-wired classes: a cycle through factories or aliases recursed until PHP exhausted the stack.

### Prior Art

- **PSR-11 meta document** — both meanings of `NotFoundExceptionInterface` are permitted.
- Several PSR-11 containers classify "not instantiable" and "no default value" as build failures rather than missing entries.

## Decision

- `NotFoundException` carries `$serviceId`. `get($id)` rethrows it only when `$serviceId === $id`; otherwise it wraps it in `ContainerException` 3115 (previous: the original exception). A `NotFoundExceptionInterface` from this container therefore always means "the id you asked for does not exist" — stricter than PSR-11 requires.
- `has()` returns false for interfaces, abstract classes and non-public constructors unless bound.
- Every exception implements `ContainerExceptionInterface`; factories and nested resolution rethrow DI exceptions unchanged and wrap only foreign errors (3112/3113).
- The last three resolution steps (compiled definition, binding, auto-wiring) run under an id-level guard (`$resolving`), covering classes, factories, aliases and compiled code alike; `AutoWiringResolver` keeps a class-level guard for `make()` and lazy initialisation.
- The guard is released in a `finally`, so a failed resolution can be retried after the binding is fixed. Because of that, the outermost failing `get()` is the one that sees an empty guard; ADR-006 uses it to report each failure once.
- Families of kariricode/contract 2.11 (ADR-005): `NotFoundException` is `NotFound`; build failures (3111–3113, 3115, 3120–3121, 3150) are `ContainerFailure`; 3114 (not instantiable) is `NotFound`.

## Consequences

### Positive

- `catch (NotFoundExceptionInterface)` is unambiguous; `has()`/`get()` stay consistent.
- Every cycle is reported with its full chain (`a → b → a`) instead of crashing the process.

### Negative

- Callers expecting a dependency's `NotFoundExceptionInterface` to bubble must catch `ContainerExceptionInterface` and inspect `getPrevious()`.
- The guard adds one `isset` and one `try/finally` per uncached resolution.

## References

- PSR-11 — https://www.php-fig.org/psr/psr-11/
- PSR-11 Meta Document — https://www.php-fig.org/psr/psr-11/meta/
- ARFA 1.3 — P4 (Protocol Agnosticism), P5 (Continuous Observability)
