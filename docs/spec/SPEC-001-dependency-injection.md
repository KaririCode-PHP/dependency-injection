# SPEC-001: KaririCode\DependencyInjection Architecture Specification

## Version

5.5.0 — 2027-01-02 (5.4.0: 2026-12-28; 4.0.0: 2026-11-27)

| Field | Value |
|---|---|
| Package | `kariricode/dependency-injection` |
| Specification | KaririCode Specification 4.11.0 |
| ARFA | 1.3, Level 1 (Core): P1, P4, P5 |
| ASVS | OWASP ASVS 5.0, Level 2 (declared; requirement map in [SECURITY.md](../../SECURITY.md)) |
| Contract | `kariricode/contract ^2.11` — `DI\BindableContainer`, `DI\ServiceProvider`, exception families |
| PSR | PSR-11 (`provide: psr/container-implementation 1.0\|2.0`), PSR-14 events |
| PHP | ^8.4 (native lazy objects, asymmetric visibility, typed constants), `ext-tokenizer` |
| Error codes | 3100–3169, prefix DI (`Exception\DiCode`), as CODE-BLOCKS.md of kariricode/exception registers it |

## Abstract

A PSR-11 container that implements kariricode/contract's `BindableContainer`, so every component provider runs on it. It auto-wires constructors, supports contextual bindings, decorator chains, named scopes, deferred providers and PHP 8.4 lazy ghosts, reports builds and failures through PSR-14, and compiles the service graph to plain PHP for production. Runtime and compiled modes are tested against each other.

---

## 1. Architecture Overview

```
providers ──bind()/instance()──► Container (final; BindableContainer + PSR-11)
                                   │  BindingRegistry · ContextualBindingRegistry · DecoratorRegistry
get($id) ────────────────────────► │  singleton cache → instance() → deferred provider
                                   │  ── id-level cycle guard ──
                                   │  compiled definitions → binding → auto-wiring
                                   │        │                 │            │
                                   │  ResolutionContext   ScopeRegistry   AutoWiringResolver ─ LazyFactory
                                   │
                                   └─► PSR-14: ServiceResolved, ResolutionFailed
freeze() ─► CompilationSource ─► ContainerCompiler ─► generated CompiledDefinitions ─► Container::fromCompiled()
```

The compiled class implements `CompiledDefinitions` and reaches container internals only through `ResolutionContext`, so `Container` stays `final` (§6.1).

---

## 2. Resolution Algorithm

```
get(id):
  try resolve(id)
  catch NotFoundException e  → e.serviceId == id ? e : ContainerException 3115 (previous e)
  catch DI exception         → as is
  catch Throwable            → ContainerException 3112
  if this call stack resolves nothing else (outermost call) → dispatch ResolutionFailed(id, code, class)
  throw

resolve(id):
  1. singletons[id]                  → return
  2. compiled, direct context, and
     no graph under construction    → compiled->resolve(id, direct); no mark and no event
  3. id in instances (instance())   → return, null included
  4. deferred provider owns id      → register + boot it, then 1 and 3 again
  5. the container's own ids        → the container
  6. id resolved by this call stack → CircularDependencyException 3150 (full chain)
  7. compiled definitions has(id), and nothing took its place at run time
                                    → compiled->resolve(id, direct, or asking when
                                      the container takes part, ADR-013)
  8. binding exists                 → by scope: build | singletons[id] | ScopeRegistry::remember(),
                                      refused when a shared service would hold it: 3122
  9. compiled autowires(id)         → as in 7
 10. instantiable class             → auto-wire, decorate
 11. otherwise                      → NotFoundException 3110 / 3114
  steps 7–10 run with the id marked (released in finally); afterwards
  dispatch ServiceResolved(id, nanoseconds)
```

A constructor or a factory may ask for a service while compiled ones, which
build each other without a mark, are under construction. When what it asks for
may need one of them, they are marked and the container takes part in that
build, so step 6 refuses the cycle where it closes; the generated class tells
which services need which (ADR-013).

A constructor may hold the container and change it while a graph is under
construction. The change reaches every service whose construction begins after
it, compiled or not. A service already under construction goes to whoever asked
for it, and is kept as the shared one unless the change gave its id another
value or definition (`ChangeDuringResolutionTest`).

A shared service is not given one of a scope, which it would keep after the
scope ends. Before the container gives a scoped service, it follows who is
waiting for it, through arguments, decorators, aliases and services that are not
shared, to the first one that is kept: a shared one is refused (3122), and one of
a scope is not. What a factory or a constructor asks for by itself is not
checked (ADR-012, `CaptiveDependencyTest`).

Argument resolution (constructors, decorators, `call()`, compiled code), first match wins: named override → `#[Inject(id)]` → contextual binding → class type that `has()` → default value → `null` if nullable → `ContainerException` 3111. A variadic receives only an explicit override.

---

## 3. Contracts

### 3.1 `Container` (final)

| Area | Members |
|---|---|
| kariricode/contract `BindableContainer` | `get()`, `has()`, `bind($abstract, $concrete = null, $singleton = false)`, `instance($abstract, mixed $value)` |
| PSR-11 | `get()`, `has()` |
| Registration extensions | `singleton()`, `scoped()`, `lazy()`, `register(Binding)`, `replace()`, `when()->needs()->give()`, `tag()`, `decorate()` |
| Core\Resolution | `tagged()`, `make($id, $overrides)`, `call($callable, $overrides)` |
| Lifecycle | `beginScope()`, `endScope()`, `addProvider()`, `boot()`, `freeze(): CompilationSource` |
| Compilation | `Container::fromCompiled(CompiledDefinitions, ?EventDispatcherInterface)`, `missingRuntimeBindings()` |
| Diagnostics (P5) | `$bindings`, `$scopes` (readonly), `$singletons` (`private(set)`) |

`bind()` reads `callable|string|null` as: closure, array callable, invokable object or `'Class::method'` → factory receiving the container; class name → auto-wired; any other string → alias of another id; `null` → `$abstract` itself. A plain function name is an alias, never a factory (ADR-005).

`has($id)` is true exactly when `get($id)` cannot throw `NotFoundException` for `$id` itself.

### 3.2 Providers

`KaririCode\Contract\DI\ServiceProvider`: `register(BindableContainer)` binds only; `boot()` runs once after every eager provider registered. `Provider\DeferredProvider` adds `provides()`: the provider registers and boots on the first request for one of those ids. `AbstractServiceProvider` supplies an empty `boot()`.

### 3.3 Compiled definitions

`CompiledDefinitions`: `has()`, `resolve($id, ResolutionContext)`, `tagged()`, `runtimeBindings()`, `runtimeContextualBindings()`, `configure(Container)`. `CompiledBindings` adds `binding()`, the binding that a service was compiled from, and `autowires()`, the classes without a binding that were compiled because a bound service needs them (ADR-013). `CompiledTables` adds constant arrays: `concrete()`, the class or the next id that an id leads to, which `make()` reads, and `decorators()` and `contextualBindings()`, which `fromCompiled()` gives to the registries as they are. For definitions without them it calls `configure()` (ADR-015).

### 3.4 Events (PSR-14)

`ServiceResolved(string $id, int $nanoseconds)` and `ResolutionFailed(string $id, int $code, class-string $exception)`; no message is carried (E-047). Without a dispatcher nothing is measured (ADR-006).

### 3.5 `ClassDiscoveryBridge`

`registerFromDiscovery(DiscoveryResult)`, `registerFromClassNames(list<string>)` and `registerFromMetadata(iterable<string|object>)` register what the DI attributes of each class declare; the first refuses a scan with errors (3164), and a metadata object gives its class in a public string `name` or `className`. A call registers the whole batch or nothing: every class is checked against the container and the rest of the batch before the container changes. A type without DI attributes registers nothing. `ATTRIBUTES` lists the class attributes the bridge reads, for a filtered scan (ADR-011).

### 3.6 `DiscoveredContainer`

`load()` gives the container compiled to `$file`, or a new one with the services that a scan of the directories finds, and binds itself in it. `compile(Container $booted)` writes the file from a new scan: the booted container tells which ids are provided at run time and which contextual bindings exist. `Console\CompileContainerCommand` is `container:compile` (ADR-014).

---

## 4. Binding Model

`Binding` is a Value Object (`final readonly`). Invariants checked at construction: non-empty id and concrete; a class concrete is instantiable; a string concrete equal to its own id is rejected unless it is a class; `Scoped` needs a scope name and other scopes refuse one, even an empty one; `lazy` needs a class name. `ConcreteKind` (ClassName, Alias, Factory, Instance) is computed once. A property-based test checks these invariants over 1,000 generated inputs (§19.3).

`BindingRegistry::set()` refuses an existing id (3100); `replace()` is the explicit override and keeps scope, scope name, tags and the place in each tag while dropping cached instances. `freeze()` seals bindings, contextual bindings and decorators; `instance()` stays writable. Lookups use `find()`, which returns null (E-036).

| Scope | Shared | Cache |
|---|---|---|
| `Transient` | no | — |
| `Singleton` | per container | `Container::$singletons` |
| `Scoped` | per active named scope | `ScopeRegistry` |

---

## 5. Compiled Definitions

The graph is checked first (ADR-012): a cycle that no lazy service ends raises 3150, a dependency that nothing provides raises 3134, and a shared service that would hold one of a scope raises 3122. `CompilationSource::$provided` holds the ids the running container gets outside the bindings: itself, `instance()` values and the ids of deferred providers.

| Binding | Generated code |
|---|---|
| Class, arguments known at build time | `new \Class($s['Dep'] ??= new \Dep(), \Class::CONST, \Enum::Case, ['k' => 1])`, where `$s` is the array of shared services |
| Dependency given at run time | `$s['Dep'] ?? $c->get('Dep', "\x01", self::NEEDS)`: the bit of the service that asks, and which services need which |
| Class with a closure contextual binding or an object default | `$c->autowire(\Class::class, "\x01", self::NEEDS)` |
| Class, lazy | `$c->lazy(\Class::class)` |
| Alias | the code of its target |
| Singleton / Scoped | `$s['id'] = …` / `$c->scoped(…)`, whose closure reads `$c->shared` |
| Service that another one needs | built inside the construction of the one that needs it, once, and by a call to its method elsewhere (ADR-015) → `PLACES` lists its lines |
| Class without a binding that a compiled service needs | a method of its own → `AUTOWIRED_MAP` |
| Factory closure, pre-built object | not compiled → `RUNTIME_BINDINGS` |
| Closure contextual binding | not compiled → `RUNTIME_CONTEXTUAL` |
| Decorators | written around the service, and replayed in `configure()` for the asking context, which loads the class of each one when it is used (ADR-015) |
| Class-name contextual bindings | written as arguments, and replayed in `configure()` |
| Tags | `TAG_MAP` |

`instance()` values are never written to the generated file (they often carry secrets). Output is deterministic (sorted ids, no timestamp), follows PER-CS, passes `token_get_all(TOKEN_PARSE)` and is written atomically (temporary file and `rename`), then invalidated in OPcache. Ids are exported with `var_export()`.

---

## 6. Error Model

Every exception extends the kariricode/exception base of its family (`ConfigurationException`, `ContainerException` or `NotFoundException` of that package) and implements `DependencyInjectionException`, an interface that extends `KaririCode\Contract\Exception\ExceptionInterface` and `Psr\Container\ContainerExceptionInterface`. Constructors are private, so instances come only from named factories, one per rule, which set the typed data a handler reads (`$serviceId`, `$decorator`, `$scope`, `$path`…) instead of the message (ADR-010). `$e->errorCode` is the `DiCode` case and `getCode()` its number; messages start with `[DI_31xx]` and never copy a foreign exception's message (E-047); the cause stays in `getPrevious()` (ADR-009).

| Code | `DiCode` case | Factory | Family |
|---|---|---|---|
| 3100 | `DuplicateBinding` | `BindingException::duplicateBinding` | Configuration |
| 3101 | `InvalidConcrete` | `BindingException::emptyId`, `emptyConcrete`, `concreteNotInstantiable`, `selfBinding`, `lazyNeedsClassName`, `lazyNeedsUserClass`, `notAStaticFactory`, `idNotInstantiable`, `overridesNeedAClassBinding` | Configuration |
| 3102 | `FrozenContainer` | `BindingException::frozenContainer`, `contextualBindingAfterFreeze`, `decoratorAfterFreeze` | Configuration |
| 3103 | `InterfaceWithoutConcrete` | `BindingException::interfaceWithoutConcrete` | Configuration |
| 3104 | `IncompleteContextualBinding` | `BindingException::incompleteContextualBinding` | Configuration |
| 3105 | `InvalidScope` | `BindingException::scopeNameMissing`, `scopeNameOnUnscoped` | Configuration |
| 3106 | `InvalidDecorator` | `BindingException::decoratorNotFound`, `decoratorNotInstantiable`, `decoratorWithoutInner`, `decoratorListedTwice` | Configuration |
| 3107 | `NotBound` | `BindingException::tagWithoutBinding` | Configuration |
| 3110 | `ServiceNotFound` | `NotFoundException::serviceNotFound` | NotFound (+ PSR-11 NotFoundExceptionInterface) |
| 3111 | `ParameterNotResolvable` | `ContainerException::parameterNotResolvable` | ContainerFailure |
| 3112 | `ResolutionFailed` | `ContainerException::resolutionFailed` | ContainerFailure |
| 3113 | `FactoryError` | `ContainerException::factoryError` | ContainerFailure |
| 3114 | `NotInstantiable` | `NotFoundException::notInstantiable` | NotFound (+ PSR-11 NotFoundExceptionInterface) |
| 3115 | `DependencyNotFound` | `ContainerException::dependencyNotFound` | ContainerFailure |
| 3120 | `ScopeNotActive` | `ScopeException::notActive` | ContainerFailure |
| 3121 | `ScopeAlreadyActive` | `ScopeException::alreadyActive` | ContainerFailure |
| 3122 | `CaptiveDependency` | `CaptiveDependencyException::heldByShared` | ContainerFailure |
| 3130 | `CompilationWriteFailed` | `CompilationException::parentNotADirectory`, `directoryNotCreated`, `temporaryFileNotWritten`, `renameFailed` | Configuration |
| 3131 | `InvalidCompiledClassName` | `CompilationException::invalidClassName` | Configuration |
| 3132 | `UncompilableService` | `CompilationException::bindingNotCompilable` | Configuration |
| 3133 | `InvalidGeneratedCode` | `CompilationException::generatedCodeInvalid` (PHP's `ParseError` in `getPrevious()`) | Configuration |
| 3150 | `CircularDependency` | `CircularDependencyException::detected` | ContainerFailure |
| 3160 | `ConflictingLifecycle` | `AttributeException::conflictingLifecycle` | Configuration |
| 3161 | `AttributedClassNotFound` | `AttributeException::classNotFound` | Configuration |
| 3162 | `MissingLifecycle` | `AttributeException::missingLifecycle` | Configuration |
| 3134 | `IncompleteGraph` | `IncompleteGraphException::missingService`, `missingArgument` | Configuration |
| 3163 | `UnnamedMetadata` | `UnnamedMetadataException::ofType` | Configuration |
| 3164 | `IncompleteDiscovery` | `IncompleteDiscoveryException::failedOn` | Configuration |

The seven named constructors of 5.0.0 that take a text — `BindingException::invalidConcrete`, `invalidScope`, `invalidDecorator` and `notBound`, `CompilationException::writeFailed`, `unresolvableService` and `invalidGeneratedCode` — are deprecated and go in 6.0.0, which gives each failure its own class (ADR-010).

3108–3109, 3116–3119, 3123–3129, 3135–3149, 3151–3159 and 3165–3169 are free. `ExceptionHierarchyTest` discovers every factory by reflection and checks that every `DiCode` case is thrown and none by two classes, the range, the family, the `DiCode` case and the prefix; `FailureDataTest` checks each rule's code, message and data; `CodeBlockRegistryTest` checks `DiCode` against CODE-BLOCKS.md.

---

## 7. Type Taxonomy (Spec V4.3.3 §5)

| Type | Category | Declaration |
|---|---|---|
| `Binding`, `CompilationSource`, `ResolutionContext`, `ParameterPlan`, events, attributes | Value Object | `final readonly class` |
| `Container`, registries, `ScopeRegistry`, `AutoWiringResolver`, `LazyFactory`, `ContainerCompiler`, `ContextualBindingBuilder` | Entity / service | `final class` |
| `ClassDiscoveryBridge` | Stateless service | `final readonly class` |
| `Scope`, `ConcreteKind` | Enum | pure (E-003) |
| `DiCode` | Enum | int-backed: the error-code table, which kariricode/exception's `ErrorCode` requires (ADR-009) |
| `CompiledDefinitions`, `DeferredProvider`, `DependencyInjectionException` | Contract | `interface` |
| `AbstractServiceProvider` | Base | `abstract class` |

---

## 8. ARFA 1.3

| Principle | Status | Implementation |
|---|---|---|
| P1 Immutable State Transformation | ✅ | `Binding` transformations return new instances; `freeze()` seals the compiled graph |
| P2 Reactive Flow Composition | N/A (Level 2) | resolution is synchronous |
| P3 Adaptive Context Awareness | N/A (Level 2) | configuration is static after `freeze()` |
| P4 Protocol Agnosticism | ✅ | providers type against the contract; PSR-11 for consumers; no transport types |
| P5 Continuous Observability | ✅ through events | `ServiceResolved`/`ResolutionFailed` feed traces, metrics and logs in kariricode/observability; profiling comes from the runtime profiler (ADR-006) |

```json
"extra": {
    "kariricode": {
        "arfa": { "version": "1.3", "level": 1 },
        "asvs": { "version": "5.0", "level": 2 },
        "spec": "4.11.0"
    }
}
```

---

## 9. Spec V4.3.3 Conformance

| Rule | Evidence |
|---|---|
| `declare(strict_types=1)`, one symbol per file, PSR-4 paths | conformance suite |
| Concrete classes `final`; no static properties; inheritance depth ≤ 2 | conformance suite |
| No `*Interface`/`*Manager`/`*Helper`/`*Util`; no serialization or magic methods; no zero-argument `getX()`/`setX()` | conformance suite |
| Pure enums (E-003); no property hooks (E-040) | conformance suite |
| Type docblocks state role, Preconditions, Thread-safety, Side effects, Example, references, `@since` (§17, C1–C5) | conformance suite |
| Section markers of 72 characters | conformance suite |
| Throw sites use named factories (§8.4); one family per exception | conformance suite, `ExceptionHierarchyTest` |
| `find()` returns null, `get()` throws (E-036) | registries, `Container` |
| No PII or foreign messages in exception messages (E-047) | `ExceptionHierarchyTest` |
| PER Coding Style (E-045, E-046), generated code included | `composer cs-check`, ADR-007 |
| Complexity budgets (§13) | `composer complexity` |
| Property-based and mutation testing (§19.3, §19.4) | `BindingPropertyTest`, `composer mutation` |
| G4 declaration (E-044) | `composer.json`, conformance suite |

The conformance suite fails on each rule it checks: six planted violations were all reported.

---

## 10. Quality Gates

Results of version 4.0.0, measured on 2026-11-27 with PHP 8.4.28. Those of 5.4.0
are in [QD-V4110-COMPLIANCE](../quality/QD-V4110-COMPLIANCE.md).

| Gate | Result |
|---|---|
| `composer phpstan` (level max; src, tests, tools, benchmarks; cognitive complexity ≤ 15) | 0 errors; one documented ignore (class generated by the benchmark) |
| `composer psalm` (level 1, src) | 0 errors; `MixedAssignment` suppressed with reason, 3 targeted suppressions |
| `composer cs-check` | 0 files to fix |
| `composer complexity` | 197 methods; one accepted breach, `Binding::__construct` (ADR-008); soft: `Container` 23 and `BindingRegistry` 11 public methods |
| `composer test` | 426 tests, 5,257 assertions (unit 151, integration 11, conformance 264) |
| `composer test-conformance` | 264 checks, 1,198 assertions |
| Line coverage (pcov) | 98.6 % of lines (706/716), 96.8 % of methods |
| `composer mutation` | MSI 86.4 % (892 mutants: 771 detected, 109 escaped, 12 not covered); Infection 0.29.14 |
| `composer security` | valid manifest; no advisories in the runtime lock or in `.kcode/composer.lock`; 0 secrets |
| `composer sbom` | CycloneDX 1.5, valid UUIDv4 serial; 4 runtime components |

Status: PASS (QD-V433; CI run 46090340366).

---

## 11. Performance

`composer bench` with version 5.2.0: median of 7 runs × 300,000 `get()` calls, 2-core VM, PHP 8.4.28, OPcache on, no coverage extension. Ranges cover two JIT-off runs.

| Scenario | JIT off: runtime → compiled | JIT tracing: runtime → compiled |
|---|---|---|
| Singleton (cached) | 29–31 → 32–33 ns | 8 → 9 ns |
| Transient, 2 dependencies | 1.51–1.62 → 0.28–0.35 µs (4.6–5.4×) | 0.94 → 0.29 µs (3.3×) |
| Transient, no dependencies | 0.40–0.41 → 0.19 µs (2.1–2.2×) | 0.31 → 0.16 µs (2.0×) |
| Lazy ghost (uninitialised) | 0.66–0.70 → 0.50–0.53 µs (1.3×) | 0.46 → 0.44 µs (1.0×) |

`benchmarks/competition` measures the same graph in Symfony, PHP-DI, Nette, Laravel, League and Pimple; its README has the results and the protocol. `benchmarks/application` serves one application with each container under PHP-FPM, on PHP 8.4 and 8.5: boot, resolution, P50, P95, P99, requests per second and memory. Events cost nothing without a dispatcher (ADR-006), and a container with one uses the asking context of ADR-013.

---

## 12. Known Limitations and Blockers

- **Fibers** share a container (ADR-013). A constructor that runs Fibers to completion must not let them ask for the service under construction: it is a cycle (3150). A **Swoole coroutine** is not a Fiber: build the shared services before sharing the container, and serve one request at a time with it.
- **Lazy ghosts** initialise on first state access, not on a method call that reads no property.
- **Decorators** apply to instances created after registration.
- **A scoped service in a shared one** is refused (3122) where the container gives it. It is not where a factory or a constructor asks for it, nor between two scopes, of which the container does not know the one that ends first, nor when a compiled lazy service takes it from a deferred provider, which the compiler does not know (ADR-012).
- **Compiled mode**: factories, pre-built objects, closure contextual bindings and `instance()` values are runtime-only (`missingRuntimeBindings()`).
- **Cross-component**: the `inspect:container` command of kariricode/cli reads a `BindingSource`. This package has none; an application writes one over `$container->bindings->all()`.

---

## 13. File Inventory

| Directory | Files | Content |
|---|---:|---|
| Attribute/ | 7 | `Decorator`, `Inject`, `Lazy`, `Scoped`, `Singleton`, `Tagged`, `Transient` |
| Core/Binding/ | 7 | `Binding`, `BindingRegistry`, `ConcreteKind`, `ContextualBindingBuilder`, `ContextualBindingRegistry`, `DecoratorRegistry`, `Scope` |
| Core/Compiler/ | 11 | `AskedServices`, `CompilationSource`, `CompiledBindings`, `CompiledDefinitions`, `CompiledTables`, `ConstructorBody`, `ContainerCompiler`, `GraphCheck`, `ResolutionContext`, `ResolutionStack`, `ServiceCode` |
| Core/ | 1 | `Container` |
| Event/ | 2 | `ServiceResolved`, `ResolutionFailed` |
| Exception/ | 13 | `DependencyInjectionException` (interface), `DiCode` and eleven exceptions |
| Integration/ | 3 | `ClassDiscoveryBridge`, `DiscoveredContainer`, `Console\CompileContainerCommand` |
| Core/Lazy/ | 1 | `LazyFactory` |
| Provider/ | 2 | `AbstractServiceProvider`, `DeferredProvider` |
| Core/Resolution/ | 3 | `AutoWiringResolver`, `InstanceBuilder`, `ParameterPlan` |
| Core/Scope/ | 1 | `ScopeRegistry` |
| **src** | **51** | 44 types tagged `@api`, 7 `@internal` |
| tests | 121 | 37 test classes (unit, integration, conformance), fixtures, support |

---

## 14. References

- KaririCode Specification V4.3.3 and ARFA 1.3 (errata E-001…E-047).
- kariricode/contract 2.11.0 — ADR-005, SPEC-001 §8.5.
- PHP-FIG PSR-11 and Meta Document — https://www.php-fig.org/psr/psr-11/
- PHP-FIG PSR-14 — https://www.php-fig.org/psr/psr-14/
- PHP RFC "Lazy Objects" — https://wiki.php.net/rfc/lazy-objects
- Symfony, "Lazy Services" — https://symfony.com/doc/current/service_container/lazy_services.html
- PHP-DI, "Performances" — https://php-di.org/doc/performances.html
- Campbell, G. A. (2017). *Cognitive Complexity*. SonarSource.
- Fowler, M. (2004). *Inversion of Control Containers and the Dependency Injection pattern*.
