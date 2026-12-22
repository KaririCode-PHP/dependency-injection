# ADR-014: The Container of an Application

**Status:** Accepted — V5.2.0
**Date:** 2026-12-22
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

The scan of kariricode/class-discovery, `ClassDiscoveryBridge` and
`ContainerCompiler` worked together only in the tests of this package. An
application had to join them itself: scan, register, boot its providers,
freeze, compile, and choose on the next request between the file and the
scan. Neither kariricode/framework nor the applications of `kcli new` did.

The framework's ADR-004 keeps attribute discovery out of the kernel: what
boots is what the entry script lists. `Application::create()` takes any
`BindableContainer`, so the place for discovery is the line of the entry
script that creates the container.

## Decision

1. `DiscoveredContainer` is that line. `load()` reads the compiled file, or
   scans the directories while there is none.
2. `container:compile`, a kariricode/console command of this package, writes
   the file. `load()` binds the `DiscoveredContainer` in the container, so
   the command is built like any other service.
3. **The file holds what the attributes declare, and nothing else.** Providers
   bind on every boot, most of them with factories, which do not compile. The
   booted container only tells the compiler which ids they provide, so a
   service that nothing provides is refused on deployment (3134), and which
   contextual bindings the application gave.
4. Compiling scans again. It gives the same file whether the running
   container was scanned or compiled.
5. kariricode/console is a development and suggested dependency, as
   kariricode/class-discovery is.

## Consequences

- An application of kariricode/framework changes one line and lists one
  command. The kernel does not change.
- A compiled file is not compared with the code. Compile on each deployment;
  in development, delete the file to scan again.
- A process that loads the files of two applications gives each its own
  `className`.

## Alternatives Considered

- **A service provider that registers what it finds.** Rejected: the kernel
  hands providers a container that only binds classes and factories, without
  scopes, tags, decorators or laziness, and it refuses to give the container
  behind it.
- **Compiling everything the booted container has.** Rejected: once compiled,
  the running container no longer holds the bindings it was compiled from, so
  a second run would lose them.
- **Comparing the age of the file with the classes on each request.**
  Rejected: it reads the directories, which is what compiling avoids.
- **The command in kariricode/cli.** Rejected: kcli does not have the
  services of the application; its console does (kariricode/cache made the
  same choice for `cache:clear`).

## References

- ADR-002, ADR-011, ADR-012, ADR-013.
- kariricode/framework, "Attribute-Driven Discovery" and "Two-Phase Boot".
