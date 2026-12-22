# ADR-012: The Graph Is Checked Before It Is Compiled

**Status:** Accepted — V5.2.0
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

## References

- ADR-002, ADR-004, ADR-011; Specification 4.8.1 §8.4.
