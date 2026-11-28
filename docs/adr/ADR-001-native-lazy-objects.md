# ADR-001: PHP 8.4 Native Lazy Ghosts for Lazy Services

## Status

Accepted — V4.0.0 (revised 2026-10-01 for Spec V4.3.3)

## Date

2026-03-01

## Context

Services that are expensive to build (report generators, remote clients, large graphs) should not be constructed until used. Before PHP 8.4, containers generated proxy classes (ocramius/proxy-manager, symfony/var-exporter): a build step, generated files, and no support for `final` or `readonly` classes.

PHP 8.4 adds `ReflectionClass::newLazyGhost()` and `newLazyProxy()`. A ghost is an instance of the real class whose initializer runs on first access to its state; a proxy forwards to a separately created instance.

### Prior Art

- **Symfony DependencyInjection** — lazy services historically used generated proxies; since Symfony 7.3 they use native lazy objects on PHP 8.4, which makes `final` and `readonly` classes lazy-capable.
- **Doctrine ORM** — replaced generated proxies with native lazy objects on PHP 8.4.
- **ocramius/proxy-manager** — code generation; cannot proxy `final` classes.

## Decision

The container creates lazy services exclusively as **ghosts** through `LazyFactory::lazyConstruct()`:

- the initializer resolves constructor arguments *on demand* and invokes the constructor through reflection, so classes without a constructor are supported (a first version called `$ghost->__construct()` and failed on them — covered by a regression test);
- identity is preserved (`$lazy === $initialized`), `final` and `readonly` classes work;
- `lazy()` accepts only instantiable user-defined classes; factories and instances cannot be lazy (validated at registration).

`LazyFactory::proxy()` remains available to callers but the container does not use it: a proxy changes identity and needs a factory, which the ghost strategy does not.

## Consequences

### Positive

- No code generation, no proxy files, `final readonly` services can be lazy.
- Dependencies of a lazy service are also deferred (verified: the logger singleton is not created until the ghost initialises).
- Lazy objects break construction-time cycles between lazy services.

### Negative

- A ghost initialises on first *state* access; calling a method that reads no property does not trigger initialisation. Services whose side effects live only in the constructor must not rely on laziness.
- Measured on this component's benchmark, creating a ghost costs ≈0.6–0.9 µs, about the price of building a small object eagerly (≈0.4–0.8 µs); laziness pays off only for services whose construction is materially more expensive.

## References

- PHP RFC: Lazy Objects — https://wiki.php.net/rfc/lazy-objects
- Symfony: Lazy Services — https://symfony.com/doc/current/service_container/lazy_services.html
- ARFA 1.3 — P1 (Immutable State Transformation)
- KaririCode Spec V4.3.3 — E-040 (no hooks on readonly properties)
