# Changelog

All notable changes to `kariricode/dependency-injection`. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [5.5.0] — 2027-01-02

### Added

- `CompiledTables`, which the generated class implements: where each id leads, the decorators and the contextual
  bindings as constant arrays. Classes that an earlier release generated work as before; compile again to gain from it.
- `CaptiveDependencyException`, code 3122 (`DiCode::CaptiveDependency`), for the first change below. Its `$chain` is the
  way from the shared service to the one of the scope, and `$scope` names the scope.

### Changed

- **A shared service is no longer given one that belongs to a scope** (ADR-012). A `singleton()` whose constructor takes
  a `scoped()` service kept the one of the first request and used it in all the others, so a worker could show the data
  of one user to the next. It is now refused with code 3122 when it is built, and the graph when it is compiled. The
  scoped service may come through an alias, a decorator, or a service that is not shared; a lazy one is refused when it
  is used. The message names both services and the way between them. Register the shared one with `scoped()` too, or
  pass the scoped one to the method that uses it. Under PHP-FPM no process kept the object, but the registration is
  refused there as well. What a factory or a constructor asks the container for by itself is not checked. Compile
  again: a class that an earlier release generated was not checked.
- `make()` refuses the id of an `instance()` value with `BindingException` 3101, "factories and instances take no
  constructor overrides", as it refuses a factory. It threw `NotFoundException` 3110, "not found in the container",
  although `has()` is true. Code that catches `NotFoundException` around `make()` for such an id has to catch
  `BindingException`, or `DependencyInjectionException` for both. A class that also has a value is still built anew.

### Fixed

- **A compiled container no longer reports a cycle that is not there** (3150). It did when an alias had a decorator that
  needs, itself or through another service, what the alias stands for: a `LoggerInterface` bound to the id of a logger,
  with a decorator whose cache writes to that logger. When such a decorator fails, the message names the alias, and no
  longer the service that it stands for. There is no need to compile again.
- A service of a deferred provider is no longer taken for a cycle (3150) when it is first asked for in one Fiber while
  another Fiber builds something that it needs. The message of a real cycle through such a service repeated its id in
  place of the one that closes the cycle.
- A service that is replaced, or that gets another tag, keeps its place in `tagged()`. It went to the end, so a
  middleware ran last after `replace()`.
- The factory of a shared service that gives null runs once. It ran at every `get()`, and each time `ServiceResolved`
  was dispatched again.

### Performance

- `Container::fromCompiled()` takes the decorators and the contextual bindings of a compiled class in one step. Each
  one was registered at every boot: with 200 of both, a boot took 204 µs and takes 1.5 µs.
- `make()` in a compiled container reads a constant array and builds no `Binding`: 1.2 µs in place of 2.0 µs for an
  interface, and the first call of a process no longer prepares a method with a branch for each service.

### Documentation

- SECURITY.md has a section on the supply chain: the runtime dependencies, the locks and
  what CI and a release check.
- SPEC-001 calls ARFA level 1 by its name in the standard, Core.
- The quality record names the correction that Xdebug had when it counted the branches.

## [5.4.1] — 2026-12-29

### Performance

- Avoid unnecessary compiled-definition lookup when registering an instance in
  an uncompiled container, and skip scope invalidation bookkeeping before any
  scope has existed. Invalidation of active scopes and in-flight factories
  remains unchanged; Fiber-owned scopes continue to be invalidated.

## [5.4.0] — 2026-12-28

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  The command `container:compile` needs `kariricode/console` 7.1 or later, the first version that accepts 3.0.
- **A large application that is compiled boots faster** (ADR-015). Registering a
  factory no longer costs more the more services there are: with 3,000 of them
  a request boots with 64% fewer instructions. The class of a decorator is
  loaded when it is used and no longer at each boot: with 50 of them, 70%
  fewer. There is no need to compile again. If the class of a compiled decorator
  was removed, the failure now comes when the service is built, as code 3112 or
  3106, and not at the boot, as 3106.
- For the development of this package only: the `fail-closed` test group covers access to an inactive scope
  and a Fiber that asks for the scope of another, the graph that the compiler refuses, and a compiled file
  that cannot be written whole; and the cognitive complexity of a method is at most 15 by the rule of DevKit.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Fixed

- **`make()` follows the bindings of a compiled container**, as it does in
  development. It threw `NotFoundException` (3110) for an interface or an alias,
  and built the class itself when the class was bound to another. A class bound
  to the id of a factory is therefore refused there too (3101), and one bound to
  the id of an `instance()` value as well (3110): ask for them with `get()`.
  Definitions compiled by 5.1 or older do not hold their bindings: compile them
  again.
- `ContainerCompiler::compile()` deletes its temporary file when the disk is full.

### Documentation

- The README now opens with what the library is for, its use cases and its
  feature families (Specification 4.11.0 §17.2, E-101). *Performance* is a table
  that names the version behind each number, *Limits* covers what is not
  injected and compiled code that is out of date, and *Documentation* lists
  ADR-011 to ADR-015. Its first example is a complete file that runs after installation.

## [5.3.2] — 2026-12-23

### Fixed

- **A compiled container applies a decorator added while its service is being
  built**, as the container that is not compiled does (ADR-013, #22). An
  application could have the decorator in development and lose it in
  production. 5.2.0 to 5.3.1 have the defect.
- A constructor inherited from a class that promotes a parameter counts as code
  that runs when the subclass gives that property a `set` hook.

### Changed

- **A constructor that takes the container and asks it for services no longer
  has the call stack read at each question** (ADR-013, #21). A request to a shop
  whose pipeline asks for its five middlewares takes 15% fewer instructions than
  in 5.3.1.

Compile again to get both: they are in the generated code.

## [5.3.1] — 2026-12-22

### Fixed

- **A compiled container refuses a cycle where a constructor or a factory
  closes it.** One that asked only once for a service under construction above
  it, or for another that needs it, had the service built twice, side effects
  included. It raises 3150, with the chain that the container gives when it is
  not compiled (ADR-013). 5.2.0, 5.2.1 and 5.3.0 have the defect.
- The chain of a cycle names an alias once, and then what it stands for, when
  the container takes part in the builds.

Update without compiling again: the correction is in the package. Then compile
again, because the generated code now tells which services need one that asks
for something at run time. Without it, what factories and constructors ask the
container for takes longer.

## [5.3.0] — 2026-12-22

### Changed

- **Compiled services are built in place**, inside the construction of the one
  that needs them (ADR-015). Against 5.2.0, building the 60 services of
  `benchmarks/competition` takes 17% fewer instructions, a request to an
  application of 301 services 11%, and a chain of ten new objects 20%. Run
  `ContainerCompiler`, or `container:compile`, again to get it: a class that
  5.2 generated keeps working as it did.
- **A compiled container boots with 40% fewer instructions and loads 8 files,
  not 12**: what builds by reflection is created when something needs it.
- `benchmarks/competition` measures two more things: a request to an
  application, and a request that has to load its classes, as under PHP-FPM.

### Fixed

- A decorator whose dependency replaces the service it decorates is created
  once, not twice, when the container takes part in the builds.
- The container that is not compiled names the service behind an alias when
  that service fails, as the compiled one does.

## [5.2.1] — 2026-12-22

### Fixed

The first two came with 5.2.0, in the compiled container, where services
build each other. Update without compiling again: the correction is in the
package, not in the generated code.

- **A constructor that changes the container is heard by the rest of the
  graph.** `instance()`, `replace()`, `bind()`, `decorate()` or a deferred
  provider, called while a graph was being built, was ignored by what was
  still to be built, and `get()` went on giving the compiled service. In 5.1
  `instance()` and `decorate()` worked. What was built before keeps what it
  took (ADR-013).
- **A cycle closed by a constructor that holds the container raises 3150.**
  It used to recurse until PHP ran out of memory.
- A shared or scoped service whose own constructor gives its id another value
  or definition is not the one kept, compiled or not: `get()` gives the new
  one from then on.
- A binding added at run time for a compiled service that was already built
  takes its place. `replace()` and `instance()` did; `bind()`, `singleton()`,
  `scoped()`, `lazy()` and `register()` left the old object.
- A discarded container frees its services at once when it takes part in the
  builds too: with an event dispatcher, or after a change.

## [5.2.0] — 2026-12-22

### Added

- `ClassDiscoveryBridge::ATTRIBUTES`: the class attributes the bridge reads,
  for class-discovery's `scanForAttributes()`. Only the classes that declare
  a service are then loaded (ADR-011).
- `UnnamedMetadataException` (3163, `DiCode::UnnamedMetadata`) and
  `BindingException::decoratorListedTwice()` (3106).
- `DiscoveredContainer` and the `container:compile` command: an application
  declares its services with attributes, scans them in development and
  compiles them on deployment, with one line changed (ADR-014).
- `ClassDiscoveryBridge::registerFromDiscovery()` takes the `DiscoveryResult`
  of class-discovery and refuses a scan that failed on some of its files with
  `IncompleteDiscoveryException` (3164, `DiCode::IncompleteDiscovery`).
- `tests/Integration/ClassDiscoveryTest.php`: discovery, bridge, container
  and compiled container with the released `kariricode/class-discovery`,
  now in `require-dev`.
- `IncompleteGraphException` (3134, `DiCode::IncompleteGraph`) and
  `CompilationSource::$provided` and `resolves()`.
- `CompiledBindings`: compiled definitions build the classes without a
  binding that bound services need, which used reflection on every request,
  and give the binding that each service was compiled from.
- `Binding::equals()`.
- Fibers share a container (ADR-013): a service that another Fiber is
  building is not a cycle, the first shared service built is the one every
  Fiber gets, and each Fiber has the scopes it began.
- `benchmarks/competition`: the same graph in Symfony, PHP-DI, Nette,
  Laravel, League and Pimple. The `compiled-container` lane of
  `kcode perf:cachegrind` keeps what the compiled container gained.
- ADR-011, ADR-012, ADR-013, ADR-014.

### Changed

- `ContainerCompiler` checks the graph before it generates code (ADR-012): a
  cycle raises 3150, and a dependency that nothing provides raises 3134.
  Both used to compile and fail when the service was requested.
- Compiled services build each other without the container, which still takes
  part inside a Fiber, when it has an event dispatcher, or when it gets a
  binding, a decorator, a value or a deferred provider for something compiled
  (ADR-013). A request that builds
  60 shared services takes 10.8 µs instead of 47.7 µs. Compile again to have
  it: a class generated by an earlier release works as before.
- Without compiling, the same graph takes 201.8 µs instead of 369.9 µs.
- A scope begun in one Fiber is no longer seen by another.
- A discarded container is freed at once, without waiting for PHP to collect
  cycles.
- `ClassDiscoveryBridge::registerFromMetadata()` refuses an entry without a
  class name (3163), which it used to skip.
- A lifecycle attribute on an interface or a trait raises 3101, the type is
  not instantiable, where it raised 3161, the class does not exist.

### Deprecated

- `AutoWiringResolver::beginResolving()` and `endResolving()`: the container
  finds cycles by id and call stack.

### Fixed

- `ClassDiscoveryBridge` registers a whole batch or nothing. A refused class
  used to leave the ones before it registered.
- The result of a directory scan is a valid batch: an interface or a trait
  without DI attributes registers nothing, where it raised 3161.
- A decorator class listed twice in a batch is refused, where it wrapped the
  service twice.
- `bind()` and `replace()` on a service that was compiled take its place. They
  were ignored without a word after `fromCompiled()`. `replace()` keeps the
  scope, and `tag()` accepts a compiled service.
- A constructor default that names a private or protected constant is compiled
  as its value. The generated code named the constant and failed when the
  service was requested.

## [5.1.1] — 2026-12-20

Documentation only: private vulnerability reports go to security@kariricode.org,
and the support boundaries are stated. No runtime changes.

## [5.1.0] — 2026-12-17

Declares KaririCode Specification 4.8.1. Nothing in the public API is
removed or renamed; codes and messages stay as they were, except the
message of 3133 (ADR-010).

### Added

- One named constructor per rule (§8.4, E-073):
  `BindingException::emptyId()`, `emptyConcrete()`,
  `concreteNotInstantiable()`, `selfBinding()`, `lazyNeedsClassName()`,
  `lazyNeedsUserClass()`, `notAStaticFactory()`, `idNotInstantiable()`,
  `overridesNeedAClassBinding()`, `contextualBindingAfterFreeze()`,
  `decoratorAfterFreeze()`, `scopeNameMissing()`, `scopeNameOnUnscoped()`,
  `decoratorNotFound()`, `decoratorNotInstantiable()`,
  `decoratorWithoutInner()` and `tagWithoutBinding()`;
  `CompilationException::parentNotADirectory()`, `directoryNotCreated()`,
  `temporaryFileNotWritten()`, `renameFailed()`, `bindingNotCompilable()`
  and `generatedCodeInvalid(\ParseError)`. The container calls them where
  it finds each fault, so `getFile()` and `getLine()` point there (E-074).
- Typed failure data, `public private(set)`: `BindingException::$serviceId`,
  `$concrete`, `$decorator`, `$scope`, `$consumer`, `$operation`;
  `CompilationException::$path`, `$className`, `$serviceId`,
  `$generatedLine`; `ContainerException::$serviceId`, `$consumer`,
  `$parameter`; `AttributeException::$class`, `$attributes`, `$attribute`;
  `ScopeException::$scope`; `CircularDependencyException::$chain`.
- `tests/Conformance/ExceptionShapeTest.php` (the shape of §8.4 and the line
  each named constructor reports), `TestNamesTest.php` (§19.8 names) and
  `tests/Unit/Exception/FailureDataTest.php` (each rule's code, message and
  data); behaviour tests now check which rule fired, not only its code.
- ADR-010.

### Changed

- 3133 gives the line of the generated file that failed the syntax check;
  PHP's message stays in `getPrevious()` (E-047).
- A registration after `freeze()` of a contextual binding or a decorator
  sets `$consumer` or `$decorator` and the service id, instead of a composed
  text in `$serviceId`.
- The `dependency-injection` lane reads every service it resolves,
  disables the cycle collector, fails on a short count and runs with
  OPcache and with JIT; the baseline is re-recorded with Devkit 1.9.0
  (§13.4, E-094).
- The eight inline analyser overrides name the tool limitation beside them
  (E-077).
- Test methods drop the `test` prefix and carry `#[Test]` (§19.8, E-091).
- CI installs KaririCode Devkit 1.9.0, pinned by SHA-256;
  `composer.json` declares Specification 4.8.1 and
  `docs/quality/QD-V480-COMPLIANCE.md` records the gates.
- The coding-standard rule set is named `@PER-CS3x0`, as PHP-CS-Fixer now
  names it.

### Deprecated

- `BindingException::invalidConcrete()`, `invalidScope()`,
  `invalidDecorator()` and `notBound()`;
  `CompilationException::writeFailed()`, `unresolvableService()` and
  `invalidGeneratedCode()`: they take a text, and go in 6.0.0. They keep
  their 5.0.0 behaviour.

## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\DependencyInjection\Binding\` | `KaririCode\DependencyInjection\Core\Binding\` |
  | `KaririCode\DependencyInjection\Compiler\` | `KaririCode\DependencyInjection\Core\Compiler\` |
  | `KaririCode\DependencyInjection\Lazy\` | `KaririCode\DependencyInjection\Core\Lazy\` |
  | `KaririCode\DependencyInjection\Resolution\` | `KaririCode\DependencyInjection\Core\Resolution\` |
  | `KaririCode\DependencyInjection\Scope\` | `KaririCode\DependencyInjection\Core\Scope\` |

- The tests mirror the new folders and `tests/` keeps only the three
  suites of §31 with the prelude of the examples and the fixtures and
  support they share (`Fixtures` becomes `Fixture`).
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.10.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.0.1] — 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.
- `composer perf-cachegrind` (`kcode perf:cachegrind`, where Valgrind is
  installed) counts the instructions behind the README's performance
  figures and fails when they grow more than 1% over the committed
  baseline.

### Changed

- Every call in `src/` with three or more arguments names them (Spec V4.3.3 §30), and the conformance suite checks it per source file (`testCallsWithThreeOrMoreArgumentsNameThem`). Behaviour is unchanged.

## [4.0.0] — 2026-11-27

Second validation pass: kariricode/contract 2.11 and Spec V4.3.3; third pass: kariricode/exception 2.0 and KaririCode Devkit (ADR-008, ADR-009). The package was never installable, so these changes are recorded under the same version. It replaces the `kariricode/di` placeholder repository, which had no source.

### Changed (breaking against the earlier 4.0.0 drafts)

- `Container` implements `KaririCode\Contract\DI\BindableContainer` and PSR-11: `bind(string $abstract, callable|string|null $concrete = null, bool $singleton = false)` and `instance(string $abstract, mixed $value)` (ADR-005).
- Requires `kariricode/contract ^2.11` (was the non-existent `^4.0`), `kariricode/exception ^2.0.2` and `psr/event-dispatcher ^1.0`.
- `instance()` accepts any value and replaces `parameter()`; `bind()` no longer takes pre-built objects (use `instance()` or `register()`).
- Providers implement `KaririCode\Contract\DI\ServiceProvider` (`register(BindableContainer)`, `boot()`); the package's `ServiceProvider` is removed and deferred loading is `Provider\DeferredProvider`.
- Exceptions implement the contract families: `NotFound`, `ContainerFailure` or `Configuration`, each through the `kariricode/exception` 2.0 base of its family, so the SPL parent follows the family (`\OutOfBoundsException`, `\LogicException`, `\InvalidArgumentException`) instead of `\RuntimeException`. `DependencyInjectionException` is an interface that every exception implements, with the contract's `ExceptionInterface` and PSR-11's `ContainerExceptionInterface`. The codes are `DiCode` cases in block 3100–3169 (prefix DI), as CODE-BLOCKS.md of `kariricode/exception` registers it; `$e->errorCode` is the case and messages start with `[DI_31xx]`. `BindingException::notBound` is 3107 (ADR-009).
- Diagnostics are properties: `$bindings`, `$scopes`, `$singletons` (no zero-argument getters); `ScopeManager` is `ScopeRegistry`; registries expose `find()` (E-036).
- `composer.json` declares `extra.kariricode.{arfa, asvs, spec}`.

### Added

- PSR-14 events `ServiceResolved` and `ResolutionFailed` (ADR-006).
- Spec V4.3.3 tooling through KaririCode Devkit with the root configs (ADR-007, ADR-008): `phpunit.xml.dist`, `phpstan.neon` (max, with the cognitive-complexity rule), `psalm.xml` (level 1), PER-CS, the ecosystem `tools/complexity.php`, Infection, `tools/sbom.php`, `tools/secret-scan.php`; `composer.lock` committed; SHA-pinned CI with the suites also on PHP 8.5 and the lowest dependencies.
- `DiCode`, the code table, checked against the registry by `CodeBlockRegistryTest`.
- Conformance suite (§29.2), property-based test of `Binding`, contract-usage tests; type docblocks with Preconditions, Thread-safety, Side effects, Example and `@since`.

### Fixed

- Exception messages no longer copy a foreign exception's message (E-047).
- Generated code follows PER-CS (`fn(`).
- The SBOM tool from an earlier attempt produced a malformed UUID and used commit SHAs as artifact hashes.

### Removed

- The abstract `DependencyInjectionException` class and its `final protected` constructor: the root is an interface and each exception has a private constructor (ADR-009).
- The tools in `require-dev`: KaririCode Devkit installs them and runs the committed configs (ADR-008).

## [4.0.0-draft.2] — 2026-09-30 (first execution-validated draft)

First release validated by execution (PHP 8.4.26, KaririCode Devkit 1.1.4). Earlier V4.0 drafts were only checked structurally; running them exposed the defects listed under *Fixed*.

### Changed (breaking against the V4.0 drafts)

- Package name `kariricode/dependency-injection` (as referenced by the KaririCode Framework).
- `Container` is `final`. Compiled code no longer extends it: generated classes implement `CompiledDefinitions` and are loaded with `Container::fromCompiled()`.
- `freeze()` returns `CompilationSource`; `ContainerCompiler::compile(CompilationSource $source, string $path, string $class = 'CompiledServices', string $namespace = ...)`.
- `bind()`/`singleton()`/`scoped()`/`register()` refuse to overwrite an id (3100); `replace()` is the explicit override.
- `freeze()` also seals contextual bindings and decorators.
- `NotFoundExceptionInterface` is thrown only for the requested id; a missing dependency is `ContainerException` 3115. `parameterNotResolvable` moved to `ContainerException` (3111). All exceptions implement `ContainerExceptionInterface`; `DependencyInjectionException` is abstract with a `final protected` constructor.
- `Scope` is a pure enum (`Scope::fromConfig()` removed); new pure enum `ConcreteKind`.
- `Binding` validates its invariants at construction and exposes `kind`; `isFactory()`/`isInstance()`/`isClassName()`/`isAlias()` removed; `null` concretes rejected.
- `Resolution\DecoratorResolver` replaced by `Binding\DecoratorRegistry`; decorators are validated at registration and built through auto-wiring.
- `#[Inject]` targets parameters only; `#[Lazy]` has no `proxy` flag (the container uses ghosts only).
- `AbstractServiceProvider` is abstract.

### Added

- Real ahead-of-time compilation: `new \Class(...)` with build-time arguments (`#[Inject]`, contextual, constants, enums, scalar/array defaults), per-service reflection fallback, `RUNTIME_BINDINGS`/`RUNTIME_CONTEXTUAL`, `Container::missingRuntimeBindings()`, deterministic output, `token_get_all(TOKEN_PARSE)` self-check.
- Id-level cycle guard covering classes, factories, aliases and compiled code.
- `ParameterPlan` cache; `Container::call()` shares constructor semantics (`#[Inject]`, contextual, variadics).
- `ScopeManager::remember()` / `forget()`; `LazyFactory::lazyConstruct()`.
- `AttributeException` (3160–3162); `BindingException::notBound` (3107) for `tag()` on an unbound id; `ClassDiscoveryBridge` accepts class names or duck-typed discovery metadata.
- `benchmarks/resolution.php`; ADR-004; compiled-vs-runtime equivalence tests.

### Fixed

- `ContainerCompiler` did not parse (`{$this::CONST}` in a heredoc): no container had ever been compiled.
- Compiled factory/instance bindings recursed forever through `parent::get()`.
- Compiled mode silently lost scoped, lazy, tagged, decorated and contextual semantics; compiled "direct instantiation" still used reflection.
- Lazy ghosts of classes without a constructor threw `Error`.
- 43 of 75 tests errored: fixtures shared one file and were not autoloadable (E-010).
- Cycles through factories or aliases exhausted the stack.
- `has()` returned true for interfaces, abstract classes and non-public constructors.
- Deferred providers were keyed by class name (two instances conflated); providers added after `boot()` were never booted.
- `new ReflectionMethod('A::b')` (deprecated in PHP 8.4) replaced by first-class callables.
- `ClassDiscoveryBridge` skipped decorator-only classes, and aliased concrete classes to type ids (returning decorators of another type).
- Generated identifiers escaped with `addslashes()` (wrong inside single quotes); now `var_export()`.
- `replace()` left stale scoped instances; self-referencing bindings and inconsistent scope names were accepted.

### Removed

- Unmeasured performance claims from ADRs and README (e.g. "0.2 µs singleton", "−40 % memory", "~15 µs userland proxies"); replaced by measured, reproducible numbers.
- Unused integrations advertised in `suggest` (`kariricode/configurator`, `kariricode/cache`).
- `phpunit.xml.dist` and tool-specific `require-dev`: `kariricode/devkit` generates configs in `.kcode/`.

### Known issues

- `kariricode/contract ^4.0` is not published on Packagist (latest: v2.8.6, without `KaririCodeException`); installation from Packagist fails until Contract V4 is released.
