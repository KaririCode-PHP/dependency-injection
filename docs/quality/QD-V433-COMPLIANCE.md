# QD-V433 Compliance — kariricode/dependency-injection 4.0.0

- **Status: PASS**
- **Date:** 2026-11-27
- **Specification:** KaririCode Spec V4.3.3 · ARFA 1.3 Level 1 · OWASP ASVS 5.0 Level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

The package is compliant only when the gates below pass in the project's CI
(E-006). They do: run
[46090340366](https://github.com/KaririCode-PHP/dependency-injection/actions/runs/46090340366)
passed the gates on PHP 8.4 and the suites on PHP 8.5 with the lowest
dependencies, at `9e3324a`, with the numbers §1 lists. §3 records the
local evidence.

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

Named arguments amended 2026-12-06: every call in `src/` with three or
more arguments names them (§30), 30 sites by the rule the other
components check, and the conformance suite checks it per source file.
The tests and conformance rows below were re-measured that day; the
source change is argument names only.

## 1. Gates required for PASS (§29.1)

| Gate | Command | Local result (2026-11-27) | CI |
|---|---|---|---|
| G1 static analysis | `composer phpstan` | level max over src, tests, tools and benchmarks, with the cognitive-complexity rule (≤ 15): 0 errors | pass |
| G1 types | `composer psalm` | level 1, 0 errors | pass |
| G1 style | `composer cs-check` | 0 of 107 files to fix | pass |
| G1 complexity | `composer complexity` | 197 methods within cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; one accepted breach, `Binding::__construct` (6 parameters, ADR-008); soft: `Container` 23 and `BindingRegistry` 11 public methods | pass |
| G1 tests | `composer test` | 463 tests, 5,441 assertions: unit 151, integration 11, conformance 301 | pass |
| G1 conformance | `composer test-conformance` | 301 checks, 1,382 assertions | pass |
| G1 mutation | `composer mutation` | MSI 86.4 % (892 mutants: 771 detected, 109 escaped, 12 not covered); covered-code MSI 87.6 % | pass |
| G1/G6 security | `composer security` | manifest valid; no advisories in the runtime lock or in `.kcode/composer.lock`; 0 secrets | pass |
| G2 documentation | review | type docblocks C1–C5 enforced by the conformance suite; ADR-001…009, SPEC-001 | — |
| G4 declaration | `extra.kariricode` | arfa 1.3 / level 1, asvs 5.0 / level 2, spec 4.3.3, error-code-range DI 3100–3169 | — |
| §32 SBOM | `composer sbom` | CycloneDX 1.5 from `composer.lock`: 4 runtime components (kariricode/contract 2.12.1, kariricode/exception 2.0.2, psr/container 2.0.2, psr/event-dispatcher 1.0.0) | pass |

## 2. Blocking prerequisites

None: the first CI run passed. The first run before it stopped at the
mutation step, because Infection 0.29 does not accept
`--show-mutations=0`; the script dropped the option.

Tracked, not blocking: a signed release tag (`git tag -s v4.0.0`; a release
created from the GitHub UI is not signed), and moving the DI row of
CODE-BLOCKS.md in kariricode/exception from claimed to released once the
tag exists.

## 3. Local evidence

- PHP 8.4.28; KaririCode Devkit 1.2.2 with the root configs (ADR-008):
  PHPUnit 12.5.37, PHPStan 2.3.7 with tomasvotruba/cognitive-complexity
  1.2.0, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.29.14.
- `composer.lock` resolves kariricode/contract 2.12.1 and
  kariricode/exception 2.0.2 from Packagist. The suites also pass with the
  lowest versions the constraints allow (`composer update --prefer-lowest`:
  kariricode/contract 2.11.0, psr/container 2.0.0) on PHP 8.4; CI runs them
  on PHP 8.5.
- Coverage (pcov, unit and integration): 98.6 % of lines (706/716), 96.8 %
  of methods (184/190).
- Mutation testing: Infection 0.29.14 generates 892 mutants where the
  review of 2026-10-01 counted 940 with Infection 0.35 (MSI 88.6 %). The
  109 survivors were not reviewed one by one in this pass.
- In the review of 2026-10-01, the conformance suite was checked against
  six planted violations (non-final class, zero-argument getter, static
  property, `throw new`, docblock without "Side effects:", marker of the
  wrong length): each was reported. Five reverted fixes were planted as
  mutants of the code (PSR-11 wrapping, compiled `new`, lazy ghost
  constructor, decorator-only discovery, cycle guard): each failed the
  suite; removing the cycle guard crashes PHP with a segmentation fault.

## 4. Judgment calls and known deviations

| Topic | Decision | Reference |
|---|---|---|
| Registration errors use `Configuration`, not `ContainerFailure` | the family's own definition covers "a binding that cannot be satisfied" | ADR-005 |
| Plain function-name strings in `bind()` are aliases | ids such as `mail` or `log` collide with PHP functions | ADR-005 |
| Psalm `MixedAssignment` suppressed project-wide | a container passes values of any type; uses narrow them first | `psalm.xml` |
| Three targeted Psalm suppressions | numeric-string ids as array keys (2), dynamic instantiation (1) | source comments |
| One PHPStan ignore | the benchmark instantiates a class it generates at run time | `phpstan.neon` |
| `Container::get()` declares its own `@throws` | PHPStan 2.3 reads the contract's `@throws NotFound when …, ContainerFailure when …` as `NotFound` alone; the fix belongs in kariricode/contract | ADR-008 |
| Exceptions on the kariricode/exception bases, `DependencyInjectionException` an interface | the container tells its own failures from foreign ones by it | ADR-009 |
| Named arguments (§30) | every call in `src/` with three or more arguments names them, `sprintf()`-style calls excepted; `testCallsWithThreeOrMoreArgumentsNameThem` checks each source file | closed 2026-12-06 |
| `Container` has 23 public methods, `BindingRegistry` 11 (soft budget 10) | the contract API plus registration helpers; splitting them would scatter one aggregate | ADR-007 |
| ASVS 5.0 Level 2 requirement map | not written yet; relevant controls today: no secrets in compiled files, no PII in messages (E-047), atomic code generation | open item |
| P5 profiling signal | supplied by the runtime profiler; events give per-service build time | ADR-006 |

## 5. ARFA 1.3

Level 1: P1 (immutable bindings, `freeze()`), P4 (contract and PSR-11), P5
(PSR-14 events). P2 and P3 do not apply (synchronous resolution, static
configuration).
