# ADR-005: Alignment with kariricode/contract 2.11

**Status:** Accepted; the exception bases and codes are amended by ADR-009 (2026-11-27)
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

kariricode/contract 2.11.0 moved the container contract out of
`KaririCode\Framework\Contract` and added an exception hierarchy (contract
ADR-005, SPEC-001 §8.5):

- `DI\BindableContainer`: `get()`, `has()`,
  `bind(string $abstract, callable|string|null $concrete, bool $singleton = false)`
  and `instance(string $abstract, mixed $value)`;
- `DI\ServiceProvider`: `register(BindableContainer $container)` and `boot()`;
- `Exception\ExceptionInterface` (E-035) and six families: `Validation`,
  `NotFound`, `Configuration`, `Protocol`, `ContainerFailure`, `Runtime`.

The contract's migration table asks this package to implement
`BindableContainer` and PSR-11, and to make its exceptions implement
`NotFound` or `ContainerFailure` plus the PSR-11 exception interfaces.

Before this decision the container required an unpublished
`kariricode/contract ^4.0`, referenced an interface that no contract version
defines (`KaririCodeException`), had no `$singleton` parameter on `bind()`
and shipped its own provider interface. Every component provider written
against the contract — the Runtime provider calls
`bind(WorkerConfig::class, …, singleton: true)` — would have failed against
it.

## Decision

1. `Container` implements `BindableContainer` and `Psr\Container\ContainerInterface`
   with the contract's parameter names (`$abstract`, `$concrete`,
   `$singleton`), so named arguments keep working. The container registers
   itself under both interfaces and its own class.
2. `instance()` accepts any value, `null` included, and replaces the former
   `parameter()`; it drops cached singletons and scoped instances of the id.
3. `bind()` interprets `callable|string|null` as follows: a closure, an array
   callable, an invokable object or a `'Class::method'` string is a factory
   that receives the container; a class name is built by auto-wiring; any
   other string is an alias of another id; `null` builds `$abstract` itself.
   A plain function name is an alias, not a factory, because ids such as
   `'mail'` or `'log'` collide with PHP functions; wrap a function as
   `my_factory(...)` to use it as a factory.
4. Providers are `KaririCode\Contract\DI\ServiceProvider`. Deferred loading,
   which the contract does not cover, is the package extension
   `Provider\DeferredProvider` (adds `provides()`).
5. Exception families:

   | Exception | Family | Why |
   |---|---|---|
   | `NotFoundException` | `NotFound` | the requested id has no entry |
   | `ContainerException`, `CircularDependencyException`, `ScopeException` | `ContainerFailure` | a bound service could not be built |
   | `BindingException`, `CompilationException`, `AttributeException` | `Configuration` | a binding that cannot be satisfied, found at boot or build |

   The contract's migration table names only `NotFound` and
   `ContainerFailure`; its own definition of `Configuration` ("a binding
   that cannot be satisfied … detect it at provider register() and fail
   fast") describes registration errors exactly, so they take that family.
6. Spec V4.3.3 conventions applied on the way: registries expose `find()`
   returning null (E-036); diagnostics are properties (`$bindings`,
   `$scopes`, `$singletons`) instead of zero-argument getters; `ScopeManager`
   is renamed `ScopeRegistry` (no `*Manager`, §29.2).

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep `kariricode/contract ^4.0` | no 4.x exists or is planned; the contract evolves additively in 2.x |
| Adapter class implementing the contract around the container | two objects for one service, and providers would not reach `scoped()` or `lazy()` |
| Treat every callable string as a factory (contract test double) | aliases to ids that match a function name would call the function |
| Registration errors as `ContainerFailure` | the edge would read misconfiguration as a build failure; `Configuration` is defined for it |

## Consequences

### Positive

- Every provider typed against the contract runs on this container.
- The edge maps container failures by family (NotFound 404 when exposed,
  Configuration and ContainerFailure 500).

### Negative

- Breaking against the V4.0 drafts: `parameter()`, the package
  `ServiceProvider`, `getBindingRegistry()`, `getScopeManager()`,
  `getSingletons()` and `ScopeManager` are gone (the package was never
  installable, so no released code depends on them).
- Installation waits for kariricode/contract 2.11.0 on Packagist.

## ARFA 1.3

P4: providers depend on the contract, not on this package.

## References

- kariricode/contract 2.11.0, ADR-005 and SPEC-001 §8.5.
- KaririCode Spec V4.3.3 §8.4, §9.3 (E-036), §29.2, §31; E-035.
- PHP-FIG PSR-11 — https://www.php-fig.org/psr/psr-11/
- Laravel, "Service Providers", deferred providers — https://laravel.com/docs/providers#deferred-providers
