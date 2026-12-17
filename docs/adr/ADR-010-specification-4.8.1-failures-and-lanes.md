# ADR-010: Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, Two Lane Modes

**Status:** Accepted — V5.1.0; amends ADR-009 (messages and codes stay as it set them)
**Date:** 2026-12-17
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

KaririCode Specification 4.8.1 gives a failure class its shape (§8.4,
E-073, E-074): one named constructor per rule, none taking a part of its
text from its caller; what a handler needs in typed properties; a private
constructor; and the exception built at the line that finds the fault, so
that its file and line point at the caller. An inline override of an
analyser names the tool limitation beside it (E-077), and a lane reads every
result it produces (§13.4, E-094).

5.0.0 had private constructors (ADR-009) and seven named constructors that
took a text: `BindingException::invalidConcrete($id, $reason)`, which the
container and `Binding` called for nine different rules,
`invalidScope($id, $reason)`, `invalidDecorator($decorator, $reason)` and
`notBound($id, $operation)`; `CompilationException::writeFailed($path,
$reason)`, `unresolvableService($id, $reason)` and
`invalidGeneratedCode($reason)`, which copied the message of PHP's
`ParseError`. Two callers of `frozenContainer()` composed its text from a
consumer and a dependency, or from a decorator and a service id, and the
exception then gave that text as `$serviceId`. Only `NotFoundException`
carried typed data. Of the eight inline overrides, five gave a reason but
not the tool limitation, and three gave nothing. The lane discarded what it resolved and ran in OPcache mode
only.

## Decision

1. **One rule per named constructor.** `BindingException` gains
   `emptyId()`, `emptyConcrete()`, `concreteNotInstantiable()`,
   `selfBinding()`, `lazyNeedsClassName()`, `lazyNeedsUserClass()`,
   `notAStaticFactory()`, `idNotInstantiable()` and
   `overridesNeedAClassBinding()` for code 3101; `scopeNameMissing()` and
   `scopeNameOnUnscoped()` for 3105; `decoratorNotFound()`,
   `decoratorNotInstantiable()` and `decoratorWithoutInner()` for 3106;
   `contextualBindingAfterFreeze()` and `decoratorAfterFreeze()` beside
   `frozenContainer()` for 3102; and `tagWithoutBinding()` for 3107.
   `CompilationException` gains `parentNotADirectory()`,
   `directoryNotCreated()`, `temporaryFileNotWritten()` and `renameFailed()`
   for 3130, `bindingNotCompilable()` for 3132 and
   `generatedCodeInvalid(\ParseError)` for 3133. Every call site uses them.
   The seven constructors that take a text are deprecated until 6.0.0 and
   keep their 5.0.0 behaviour. Codes and messages stay as they were, except
   that 3133 now gives the line of the generated file instead of PHP's
   message, which stays in `getPrevious()` (E-047).
2. **Typed failure data.** `BindingException::$serviceId`, `$concrete`,
   `$decorator`, `$scope`, `$consumer` and `$operation`;
   `CompilationException::$path`, `$className`, `$serviceId` and
   `$generatedLine`; `ContainerException::$serviceId`, `$consumer` and
   `$parameter`; `AttributeException::$class`, `$attributes` and
   `$attribute`; `ScopeException::$scope`; and
   `CircularDependencyException::$chain`. They are `public private(set)`,
   set by the named constructor after `new self`.
   `CompilationException::$line` would clash with `Exception::$line`.
   Identifiers that locate a fault stay quoted in the messages: a service
   id, a class, a scope, a path the container was told to write.
3. **Inline overrides.** Each of the eight names the tool limitation
   beside it. Removing them was tried: without any one of them PHPStan or
   Psalm reports an error, so all eight stay.
4. **Lanes.** `dependency-injection` reads every service it resolves
   (`instanceof`, which does not initialise a lazy ghost), disables the cycle
   collector and fails when the count of resolved services differs from the
   expected one; it now runs with OPcache and with JIT. Instructions per
   steady pass on PHP 8.4.28, `tools/quality/devkit-instructions.json`:

   | Mode | 5.1.0 (baseline) | 5.0.0, same lane |
   |---|---|---|
   | opcache | 31,441,092 | 31,441,092 |
   | jit | 19,736,373 | 19,736,373 |

   The resolution path did not change. The 5.0.0 baseline, 30,105,068, was
   recorded by an earlier Devkit on the earlier lane, which measures
   30,968,074 with Devkit 1.9.0 on either version. The runs set
   `opcache.file_update_protection=0` through `PHP_INI_SCAN_DIR`: with its
   default of 2 seconds, Devkit 1.9.0 can count about 240,000 more
   instructions in the first lane of a run.
5. **What waits for 6.0.0.** A class for each failure (`ExceptionShapeTest`
   lists the six classes with several codes) and the removal of the
   deprecated named constructors.

## Consequences

- A handler reads the service id, the decorator, the scope, the path or the
  line from typed properties; messages are not part of the compatibility
  promise (§32.3).
- A 5.0 caller of the seven deprecated named constructors keeps working
  until 6.0.0.
- `BindingException` has 25 public methods, over the soft budget of 10 that
  the complexity gate warns about; one class per failure, in 6.0.0, brings
  it back.
- `composer perf-cachegrind` gates the resolution path in both modes, where
  Valgrind is installed.

## Alternatives Considered

- **One named constructor that takes a rule from an enum.** Rejected: one
  constructor would state many rules, and §8.4 asks for one rule each.
- **A class for each failure now.** Rejected: a `catch` of
  `BindingException` would no longer see them, which breaks callers inside
  5.x (§32.3).
- **New codes for the new rules.** Rejected: a handler that tests
  `getCode()` would stop matching inside 5.x.

## References

- KaririCode Specification 4.8.1 §8.4, §13.3, §13.4, §29.2, §32.3; errata
  E-047, E-073, E-074, E-077, E-094.
- `kariricode/exception` SPEC-001 §2.3 and §4; its ADR-006.
- ADR-004, ADR-008, ADR-009.
