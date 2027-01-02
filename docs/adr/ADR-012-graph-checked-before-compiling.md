# ADR-012: The Graph Is Checked Before It Is Compiled

**Status:** Accepted — V5.2.0; amended in V5.5.0
**Date:** 2026-12-22
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

`ContainerCompiler` accepted a graph that could not work. A cycle compiled
to methods that called each other, and the container's guard raised 3150
when one of them was requested. A required parameter that nothing provides
compiled to `$c->autowire()`, which raised 3111 then. Both are known at
build time, and both reached production as a failure of the first request
for that service.

## Decision

1. `ContainerCompiler::generate()` runs `GraphCheck` before it writes any
   code. The check starts at every binding and follows what each service
   asks for, by the rules of `AutoWiringResolver`: `#[Inject]`, contextual
   bindings, the type, then the default or null. Decorators count with the
   service they wrap, and a class without a binding counts when something
   needs it.
2. A cycle raises `CircularDependencyException` (3150) with the whole chain,
   the exception the running container raises.
3. A dependency that nothing provides raises `IncompleteGraphException`
   (3134), with the service, its consumer and the parameter.
4. **What is provided at run time is known to the check**: factories and
   pre-built objects, which are bindings; and the ids given with
   `instance()` or by a deferred provider, which `freeze()` now lists in
   `CompilationSource::$provided`. An id that only the running application
   has, such as the current request, is given to the compiling container
   with a factory or `instance()`, as `missingRuntimeBindings()` already
   asked for the first.
5. A lazy service ends a cycle, because it builds nothing until it is used.
   What it needs is still checked.

## Consequences

- A build fails where the first request used to. An application that compiled
  with such a graph must fix it or provide the missing id.
- A factory is opaque: a cycle through its closure is still found at run
  time, by the guard of ADR-004.
- With the bindings known to be acyclic, compiled services can call each
  other without the guard.

## Alternatives Considered

- **A separate `validate()` that the application calls.** Rejected: a check
  that has to be remembered does not protect the build that forgot it.
- **kariricode/class-discovery's `CircularDetector`.** Rejected: its graph
  follows declared types and does not know bindings, aliases, `#[Inject]`,
  contextual bindings or lazy services.

## Amendment — V5.5.0 (2027-01-01)

A service of a scope could live on in a shared one. A `singleton()` whose
constructor takes a `scoped()` service was built once, with the one of the first
request, and served all the others with it: in a worker, the data of one user
reached the next. Nothing failed, compiled or not. Specification 4.11.0 §12 says
that per-request data is never stored on a shared singleton, and no document of
this package allowed it.

1. **The check refuses it** with `CaptiveDependencyException` (3122), which holds
   the way from the shared service to the scoped one. It follows constructors,
   decorators, aliases, classes without a binding and services that are not
   shared, for these live as long as the one that holds them. What a lazy service
   needs counts too, although it ends a cycle.
2. **The running container refuses the same graphs**, compiled or not, for what
   is bound at run time. When it is about to give a scoped service, the call
   stack says who is waiting for it. The stack is read only when a shared
   service, or one that the compiler did not know, is under construction. A lazy
   service is refused when it is used.
3. **What a factory or a constructor asks for by itself is not checked**, in
   either mode. It may read the scoped service and let it go, and the check
   cannot tell; a factory was opaque already.
4. **Between two scopes nothing is refused.** They are names that the application
   opens and closes, and the container does not know which one ends first.

It follows that:

- A registration that did no harm under PHP-FPM, where no process keeps a service
  for the next request, is refused there as well. The same code runs in a worker.
- A class generated before V5.5.0 was not checked: compile again.
- A scoped service costs more to get: 6,000 instructions instead of 5,200 in a
  compiled container, and 6,800 instead of 5,600 in one that is not. The two
  lanes of `perf:cachegrind`, which get none, moved by 0.1% and by nothing.
- One case stays open. A compiled lazy service that takes a scoped one from a
  deferred provider is not refused: the compiler does not know what the provider
  binds, and to find out who holds the lazy service would cost a reading of the
  stack each time that one is created.

Two alternatives were rejected. A proxy that finds the service of the current
scope at each call needs generated classes, which ADR-001 avoids, and hides a
lookup in every call. To refuse what a factory asks for as well would refuse the
ones that only read it.

## References

- ADR-001, ADR-002, ADR-004, ADR-011; Specification 4.8.1 §8.4, 4.11.0 §12.
