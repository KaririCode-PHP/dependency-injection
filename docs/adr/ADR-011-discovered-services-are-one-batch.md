# ADR-011: Discovered Services Are Checked as One Batch

**Status:** Accepted — V5.2.0
**Date:** 2026-12-21
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

`ClassDiscoveryBridge` takes class names, or the metadata that
kariricode/class-discovery returns, and registers what the DI attributes
declare. Its tests used stand-ins for the metadata. Run with the released
class-discovery 3.2.1, version 5.1.1 showed four faults:

1. The result of a directory scan was refused (3161) at the first interface
   or trait, because `class_exists()` is false for both.
2. An entry without a class name was skipped without a word.
3. Classes were registered one by one, so a fault in the middle of a batch
   left the services before it in the container.
4. A decorator class listed twice wrapped the service in it twice. A service
   class listed twice was already refused (3100).

A second question was how much of the metadata can replace the bridge's own
Reflection. The default scanners read tokens and load nothing, so the
metadata has the names of the attributes and not their arguments, which can
be any constant expression (`id: Clock::class`); and it is keyed by attribute
name, so two `#[Tagged]` are one entry.

## Decision

1. **Check the batch, then apply it.** The bridge plans every binding and
   decorator first, with the rules that the container applies on its own:
   the id is free in the container and in the batch (3100), the container is
   not frozen (3102), the service is instantiable (3101), the decorator is
   valid (3106). Only then does it call `decorate()` and `register()`. A
   refused batch leaves the container unchanged.
2. **A type without DI attributes registers nothing**, whether it is a
   class, an interface, a trait or an enum. A name that is no type is still
   refused (3161). A lifecycle needs a type that can be instantiated (3101);
   the bridge checks it, because `Binding` reads the name of an interface as
   an alias.
3. **An entry that names no class is refused** with
   `UnnamedMetadataException` (3163), a class of its own as Specification
   4.8.1 §8.4 asks.
4. **A batch lists a decorator class once** (3106).
5. **Metadata selects the classes; Reflection reads their attributes.**
   `ClassDiscoveryBridge::ATTRIBUTES` lists the class attributes of this
   package for `AttributeScanner::scanForAttributes()`, which already
   filters by name without loading code. Reflection stays for the classes
   that pass, because only it has the arguments and every repetition.

## Measurements

Register time and peak memory of one process, median of 5, PHP 8.4.28
without OPcache, 2-core VM; one class in twenty declares a service.

| Classes | Whole scan | `scanForAttributes(ATTRIBUTES)` |
|---:|---|---|
| 100 | 3.2 ms, 2.1 MiB | 1.4 ms, 1.2 MiB |
| 1,000 | 35.9 ms, 10.7 MiB | 3.9 ms, 1.7 MiB |
| 10,000 | 292 ms, 97.5 MiB | 20.3 ms, 6.6 MiB |

The scan itself takes 1.4–2.9 s for 10,000 files in both columns, so the
filter saves memory more than it saves time. It also keeps a class whose
optional parent is not installed from being loaded.

## Consequences

- `registerFromMetadata($scanner->scan($paths)->getClasses())` works on a
  directory with interfaces, traits and enums.
- A caller that relied on unnamed entries being skipped now gets 3163. A
  lifecycle on an interface or a trait gives 3101, where it gave 3161.
- kariricode/class-discovery enters `require-dev`, so the pipeline is tested
  with the real package. It stays optional at run time.
- The same decorator class registered by two separate calls still wraps
  twice: the container does not say which decorators it holds.

## Alternatives Considered

- **A metadata contract in kariricode/contract.** Not now: the bridge reads
  one property, and 3163 refuses what does not have it. The contract would
  need releases of three packages, in order. (See the addendum.)
- **Building the bindings from `ClassMetadata::$attributes`.** Rejected: the
  arguments and the repetitions are missing.
- **Skipping metadata whose `attributes` has no DI name, inside the bridge.**
  Rejected: on an object of another shape it would drop services silently.
- **Merging class-discovery's `DependencyGraph` into the compiler.**
  Rejected: it follows declared types and does not know bindings, aliases,
  `#[Inject]` or contextual bindings.

## Addendum (2026-12-22): a typed entry

`registerFromDiscovery(DiscoveryResult $found)` takes the public contract of
kariricode/class-discovery, so the boundary has a type without a release of
another package. It also reads what `getClasses()` leaves out: a scan with
errors may have missed a service and is refused with
`IncompleteDiscoveryException` (3164). `registerFromMetadata()` stays for
other scanners and for a caller that accepts a partial result.

The structural graph of class-discovery stays out of the container, as
decided above; ADR-012 checks the graph that the container will build.

## References

- KaririCode Specification 4.8.1 §8.4, §29; erratum E-047.
- ADR-003, ADR-009, ADR-010; kariricode/class-discovery ADR-001.
