# ADR-009: Exceptions on the kariricode/exception Bases, Codes in DiCode

**Status:** Accepted; amends ADR-004 and ADR-005 (families, codes and messages stay as they set them)
**Date:** 2026-11-27
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

ADR-004 and ADR-005 built the exceptions on an abstract
`DependencyInjectionException` (extends `\RuntimeException`, implements the
contract's `ExceptionInterface` and PSR-11's `ContainerExceptionInterface`)
with a final protected constructor, seven final classes, one
kariricode/contract family each, and integer codes from 3100–3169 written
in every factory.

kariricode/exception 2.0 now provides that machinery for every component:
abstract bases for the six families, each extending the matching SPL
exception and implementing its contract family; the `ErrorCode` interface
for a code enum, with `prefix()` and `block()`; the `[PREFIX_code]` message
prefix, applied with control characters escaped; and CODE-BLOCKS.md, the
registry of record for code blocks (Spec V4.3.3 §8.4). It lists 3100–3169
for kariricode/dependency-injection under the prefix DI, status claimed.

The container depends on the root type: `get()` and factory invocation let
the package's own exceptions pass through and wrap any other throwable
(ADR-004).

## Decision

- `DiCode`, an int-backed enum implementing `ErrorCode`, holds the 24 codes
  the factories used, with the same numbers: prefix DI, block 3100–3169.

  | Range | Area | Exception (family) |
  |---|---|---|
  | 3100–3109 | registration | `BindingException` (Configuration) |
  | 3110–3119 | resolution | `NotFoundException` (NotFound: 3110, 3114); `ContainerException` (ContainerFailure: the rest) |
  | 3120–3129 | scope lifecycle | `ScopeException` (ContainerFailure) |
  | 3130–3139 | compilation | `CompilationException` (Configuration) |
  | 3150–3159 | circular dependencies | `CircularDependencyException` (ContainerFailure) |
  | 3160–3169 | attribute discovery | `AttributeException` (Configuration) |

  3140–3149 stays reserved.
- The seven classes extend the kariricode/exception base of their family:
  `ConfigurationException` (extends `\InvalidArgumentException`),
  `ContainerException` (extends `\LogicException`) or `NotFoundException`
  (extends `\OutOfBoundsException`). Each keeps a private constructor behind
  its named factories. `NotFoundException` still implements PSR-11's
  `NotFoundExceptionInterface` and carries `$serviceId`.
- `DependencyInjectionException` becomes an interface that extends the
  contract's `ExceptionInterface` and PSR-11's `ContainerExceptionInterface`.
  Every class implements it, so `catch (DependencyInjectionException $e)`
  still means "any container failure", and the container still tells its
  own failures from foreign ones.
- Messages keep their wording, now after the `[DI_3110]` prefix.
  Identifiers keep their single quotes: the base escapes control characters
  in the whole message, and JSON quoting would double every backslash of a
  class name.
- `DiCode` is the one backed enum besides the pure ones §10 and E-003 ask
  for, because `ErrorCode` extends `BackedEnum`. `CodeBlockRegistryTest`
  reads `vendor/kariricode/exception/CODE-BLOCKS.md` and checks the DI row,
  the block and the layout above. The row moves from claimed to released,
  in kariricode/exception, when 4.0.0 is tagged.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Drop the root type, as kariricode/circuit-breaker did | the container needs it to let its own failures pass through and wrap the rest |
| Keep the abstract class between the bases and the seven classes | a class has one parent, and it has to be the family base |
| Quote identifiers with the base's `quote()` | it would double the backslashes of every class name the messages carry; control characters are escaped anyway |

## Consequences

### Positive

- One exception model across the components; edges and logs read the same
  `errorCode`, prefix and family everywhere.
- The codes and their layout are one enum, and CI checks them against the
  registry.

### Negative

- `kariricode/exception` ^2.0.2 is a runtime dependency.
- The SPL parent follows the family: the Configuration exceptions now
  extend `\InvalidArgumentException`, the ContainerFailure ones
  `\LogicException` and `NotFoundException` `\OutOfBoundsException`, where
  all extended `\RuntimeException`. A handler that caught
  `\RuntimeException` catches `DependencyInjectionException` or a family
  instead.
- Messages gained the `[DI_31xx]` prefix; anything that matched a whole
  message must match its tail.

## ARFA 1.3

P4 is unchanged: exceptions carry codes and families, never transport
data. P5: one table of codes, checked against the registry.

## References

- KaririCode Spec V4.3.3 §8.1, §8.4, §10 and errata E-003, E-047.
- kariricode/exception 2.0.2: `ErrorCode`, `ErrorCodeTable`, the family bases and CODE-BLOCKS.md (https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md).
- ADR-004, ADR-005; kariricode/circuit-breaker ADR-006.
- PSR-11 — https://www.php-fig.org/psr/psr-11/
