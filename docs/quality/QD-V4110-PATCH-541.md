# Quality record: dependency-injection 5.4.1

This patch follows KaririCode Specification 4.11.0 (§29.4) and the admitted
DevKit 1.15.0 (PHAR SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`).
Runtime and test revision: [`b6e0154`](https://github.com/KaririCode-PHP/dependency-injection/commit/b6e01546a733a39b4d7edbfeb347c9fd64f7b9de),
Git tree `021f4aceb92a045d717b39f2105ba418ddbb0664`. Measurements and review date:
2026-12-29. The successor changes only the release documentation; final hosted
CI and the exact release-commit G6 receipt must be verified before publication.
The [5.4.0 record](QD-V4110-COMPLIANCE.md) remains historical evidence.

## Automated evidence (G1)

| Check | Result at runtime revision |
|---|---|
| Hosted gates PHP 8.4, PHP 8.5 and conformance | PASS ([CI 52493268150](https://github.com/KaririCode-PHP/dependency-injection/actions/runs/52493268150)) |
| Unit, integration and conformance | PASS, 988 tests and 8,120 assertions |
| PHPStan, Psalm, style, complexity | PASS; existing approved complexity baseline unchanged |
| Algorithmic cost | PASS, no new findings |
| Lines (PCOV, full suite) | PASS, 1,407/1,417 overall (99.29%); Core 1,095/1,104 (99.18%) |
| Branches (Xdebug, conservative lower bound) | PASS, 1,428/1,525 overall (93.64%); Core 1,241/1,332 (93.17%) |
| Mutation | PASS, MSI 88.86%, covered-code MSI 89.2%, mutation coverage 99% |
| Specification | PASS, no failure |
| Documentation examples | PASS, 43 runnable examples |
| Security | PASS at the runtime revision; see G6 below |

The branch measurement used PHP 8.4.29 and Xdebug 3.4.5 on the unmodified
source. The complete instrumented run encountered a native Xdebug crash;
`FiberTest` reproduced exit 11 in isolation. This is not treated as a passed
full branch/path run. Instead, collect the successful unit suite and seven
integration classes separately with `kcode test --path-coverage --coverage-php`
and merge the resulting PHP_CodeCoverage objects with their native `merge()`
method before counting executable and executed branches. The seven classes are
ChangeDuringResolutionTest, ClassDiscoveryTest, CompiledContainerTest,
DirectResolutionTest, DiscoveredContainerTest, FullPipelineTest and InPlaceTest.
Uncovered branches remain in the denominator. The measured lower bound itself
exceeds §19.5's 80% overall and 90% domain budgets. All tests, including the Fiber
suite, passed in the separate complete ordinary run. No source, gate, or threshold
was changed for coverage collection. Path coverage is not claimed as complete.

### Instruction counts (PHP 8.4.28 / Valgrind 3.24.0)

| Lane | Original baseline | Candidate | Change |
|---|---:|---:|---:|
| Dependency injection, OPcache | 30,165,386 | 27,792,085 | -7.87% |
| Dependency injection, JIT | 18,742,293 | 17,317,369 | -7.60% |
| Compiled container, OPcache | 42,043,178 | 38,413,500 | -8.63% |
| Compiled container, JIT | 40,901,550 | 37,270,800 | -8.88% |

All four lanes pass the unchanged 1% tolerance. The downstream Framework boot
experiment isolates the two modified source files; its exact published-dependency
candidate must be measured independently before Framework admission.

## Manual decisions (G2–G5)

Review date 2026-12-29, revision `b6e01546a733a39b4d7edbfeb347c9fd64f7b9de`,
maintainer-authorized engineering review. This is a patch-delta review, not a new
independent certification of all historical implementation.

- G2: Reviewed the public method documentation, upgrade compatibility, README,
  and changelog against the two changed implementation paths; the documentation
  describes the invariant and does not present historical competitive benchmarks
  as a new measurement. Runnable examples passed.
- G3: No P0 found in the patch. A null compiled container cannot satisfy
  `compiles()`, so skipping its compiled-definition lookup preserves behavior.
  A scope-free registry cannot hold an in-flight scoped factory. Once a scope
  has opened, the generation check is retained even after it closes; the
  end/reopen regression test verifies that a suspended factory cannot cache an
  invalidated result. Fiber-owned registries continue to receive invalidation.
- G4: ARFA 1.3 level 1 and ASVS 5.0 level 2 remain declared and unchanged;
  the existing evidence and fail-closed tests are preserved. No new authority
  boundary or public API is introduced.
- G5: The change removes unnecessary work and introduces no new known §18
  antipattern. Existing complexity disposition remains unchanged.

[Issue #30](https://github.com/KaririCode-PHP/dependency-injection/issues/30)
contains separately recorded, nonblocking 5.4.0 follow-ups. This patch does not
claim those follow-ups are resolved or make an incompatible API change.

## G6 — security evidence

The exact runtime revision passed the approved six-provider admission runner
([run 52494442400](https://github.com/KaririCode-PHP/devkit/actions/runs/52494442400)):
all six providers completed, zero findings, fail-closed suite and verification
passed. Receipt archive SHA-256:
`01956fe32a454a1ea62ff1acc2ff40ec4205a3c0348d1f172186ec4760aeccf6`.
The signed release must carry a fresh receipt for the exact final release commit;
this earlier receipt cannot certify a changed revision.
