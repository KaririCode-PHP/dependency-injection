# ADR-002: Ahead-of-Time Compiled Definitions by Composition

## Status

Accepted — V4.0.0 (revised 2026-10-01; supersedes the inheritance-based design)

## Date

2026-03-01

## Context

A dynamic container pays reflection and lookup costs whenever it builds an object. Compiling the graph to PHP moves that work to deploy time.

The first V4.0 design generated `CompiledContainer extends Container`. Executing it revealed that the design did not hold:

- the compiler did not parse — `{$this::CONST}` is not valid heredoc interpolation — so no container was ever compiled;
- factory and instance bindings compiled to `parent::get()`, which re-enters the compiled dispatch (infinite recursion);
- compiled "direct instantiation" still called the reflection-based builder;
- scoped, lazy, tagged, decorated and contextual semantics were silently lost in compiled mode;
- inheritance forced `Container` to be non-final (Spec V4.3.3 §6.1) and exposed a fragile protected API.

### Prior Art

- **Symfony DependencyInjection** — `PhpDumper` emits a container class with one factory method per service.
- **PHP-DI 6** — `enableCompilation()` dumps definitions into a PHP class, closures included.

## Decision

1. `ContainerCompiler` generates a class implementing `CompiledDefinitions`. The container consumes it by composition: `Container::fromCompiled($definitions)`. `Container` is `final`.
2. Generated code reaches container internals only through `ResolutionContext`, a readonly object holding closures over private container methods (`singleton`, `scoped`, `decorate`, `lazy`, `autowire`) plus the decorator registry, so undecorated services skip the decorate round-trip.
3. Class bindings compile to `new \Class(...)` with arguments resolved at build time by the same rules as `AutoWiringResolver` (`#[Inject]`, contextual bindings, container types, constant/enum/scalar defaults, nullables). When one argument cannot be expressed, only that service falls back to `$c->autowire()`.
4. Factories, pre-built objects, closure contextual bindings and `instance()` values are runtime state: they are listed (`RUNTIME_BINDINGS`, `RUNTIME_CONTEXTUAL`) and must be registered again; `Container::missingRuntimeBindings()` reports gaps. `instance()` values are never written to disk.
5. Output is deterministic and passes `token_get_all(TOKEN_PARSE)` before an atomic write.

## Consequences

### Positive

- Runtime and compiled modes resolve the same graph; equivalence tests generate, load and execute compiled code.
- Measured: transient services resolve 1.5–2.3× faster compiled (see SPEC-001 §10).
- Cycles in compiled code raise `CircularDependencyException` through the container's id-level guard instead of exhausting the stack.

### Negative

- Cached singletons cost the same in both modes; lazy ghost creation is ~10 % slower compiled (closure indirection through `ResolutionContext`).
- Requires `ext-tokenizer` (enabled by default in PHP) for the syntax check.
- Runtime-only definitions must be re-registered after `fromCompiled()`; forgetting one yields `NotFoundException` for that id.
- Unlike PHP-DI, factory closures are not compiled; closure compilation (source extraction of capture-free closures) is a candidate for a later version.

## References

- Symfony: Compiling the Container — https://symfony.com/doc/current/components/dependency_injection/compilation.html
- PHP-DI: Performances — https://php-di.org/doc/performances.html
- PHP-DI 6 announcement — https://php-di.org/news/21-php-di-6-compiled-container.html
- ARFA 1.3 — P4 (Protocol Agnosticism), P5 (Continuous Observability)
- KaririCode Spec V4.3.3 — §6.1 (`final` on concrete classes)
