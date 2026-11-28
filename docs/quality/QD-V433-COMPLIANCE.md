# QD-V433 Compliance — kariricode/dependency-injection 4.0.0

- **Status: PENDING**
- **Date:** 2026-10-01
- **Specification:** KaririCode Spec V4.3.3 · ARFA 1.3 Level 1 · OWASP ASVS 5.0 Level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

The package is compliant only when the gates below pass in the project's CI
(E-006). §3 records the local evidence; it supports the expectation and is
not the verdict.

## 1. Gates required for PASS (§29.1)

| Gate | Command | Local result (2026-10-01) | CI |
|---|---|---|---|
| G1 static analysis | `composer phpstan` | level max, 0 errors | pending |
| G1 types | `composer psalm` | level 1, 0 errors | pending |
| G1 style | `composer cs-check` | 0 files to fix | pending |
| G1 complexity | `composer complexity` | 0 failures, empty baseline | pending |
| G1 tests | `composer test` | 161 tests, 3,971 assertions (Unit, Integration) | pending |
| G1 conformance | `composer test-conformance` | 254 checks, 1,126 assertions | pending |
| G1 mutation | `composer infection` | MSI 88.6 % (940 mutants: 833 detected, 107 escaped; mutation coverage 100 %) | pending |
| G1/G6 security | `composer security` | manifest valid, no advisories, 0 secrets | pending |
| G2 documentation | review | type docblocks C1–C5 enforced by the conformance suite; ADR-001…007, SPEC-001 | — |
| G4 declaration | `extra.kariricode` | arfa 1.3 / level 1, asvs 5.0 / level 2, spec 4.3.3 | — |
| §32 SBOM | `composer sbom` | CycloneDX 1.5 generated from the harness lock | pending |

## 2. Blocking prerequisites

1. Publish kariricode/contract 2.11.0 (its own QD is PENDING on the first CI
   run and a signed tag). Until then `composer install` cannot resolve the
   package outside a harness.
2. Commit `composer.lock` resolved against the published contract (§32).
3. First CI run of `.github/workflows/ci.yml`.
4. Signed release tag (`git tag -s v4.0.0`).

## 3. Local evidence

- PHP 8.4.26, Composer 2.10, PHPUnit 12.5, PHPStan 2.2, Psalm 6.19,
  PHP-CS-Fixer 3.95, Infection 0.35 (versions from the harness lock).
- The contract was a local path stub holding the 2.11.0 types copied from
  the KC Contract record (`ExceptionInterface`, six families,
  `DI\BindableContainer`, `DI\ServiceProvider`); it is not shipped.
- The conformance suite was checked against six planted violations
  (non-final class, zero-argument getter, static property, `throw new`,
  docblock without "Side effects:", marker of the wrong length): each was
  reported.
- Five reverted fixes were planted as mutants of the code (PSR-11 wrapping,
  compiled `new`, lazy ghost constructor, decorator-only discovery, cycle
  guard): each failed the suite; removing the cycle guard crashes PHP with a
  segmentation fault.

## 4. Judgment calls and known deviations

| Topic | Decision | Reference |
|---|---|---|
| Registration errors use `Configuration`, not `ContainerFailure` | the family's own definition covers "a binding that cannot be satisfied" | ADR-005 |
| Plain function-name strings in `bind()` are aliases | ids such as `mail` or `log` collide with PHP functions | ADR-005 |
| Psalm `MixedAssignment` suppressed project-wide | a container passes values of any type; uses narrow them first | `psalm.xml` |
| Three targeted Psalm suppressions | numeric-string ids as array keys (2), dynamic instantiation (1) | source comments |
| One PHPStan ignore | the benchmark instantiates a class it generates at run time | `phpstan.neon` |
| `Container` has 23 public methods, `BindingRegistry` 11 (soft budget 10) | the contract API plus registration helpers; splitting them would scatter one aggregate | ADR-007 |
| ASVS 5.0 Level 2 requirement map | not written yet; relevant controls today: no secrets in compiled files, no PII in messages (E-047), atomic code generation | open item |
| P5 profiling signal | supplied by the runtime profiler; events give per-service build time | ADR-006 |

## 5. ARFA 1.3

Level 1: P1 (immutable bindings, `freeze()`), P4 (contract and PSR-11), P5
(PSR-14 events). P2 and P3 do not apply (synchronous resolution, static
configuration).
