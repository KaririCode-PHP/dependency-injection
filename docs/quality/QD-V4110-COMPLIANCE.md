# QD-V4110-COMPLIANCE: kariricode/dependency-injection

Quality record of version 5.5.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2027-01-02 on revision [`6ba0ef676`](https://github.com/KaririCode-PHP/dependency-injection/commit/6ba0ef6763db18961d746192ff9229e33aa9cb8c),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add the version, its date and these results, drop one line of the changelog, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 274 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 357 methods within the budgets, 1 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 51 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | dependency-injection: 27,828,089 opcache (+0.13%), 17,381,365 jit (+0.37%); compiled-container: 38,529,000 opcache (+0.30%), 37,260,300 jit (-0.03%) instructions per steady pass; the change is against 5.4.1, counted on the same machine | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 1,069 tests, 8,497 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.26% (1,485 of 1,496), domain 99.15% (1,166 of 1,176); branches not counted for this version | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 89%, 2,016 mutants, 219 not detected, 7 not covered | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 424 tests, 2,321 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 60 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 45 run, 9 illustrative | pass |

Complexity accepts 1 legacy breach (§13.2), listed in `tools/complexity-baseline.json`:

- `Binding::__construct` (parameters): The value object of one registration: five promoted fields and the tag list, which the constructor stores deduplicated, so it cannot be promoted; callers build it through bind(), singleton(), scoped() and the with*()/as*() transformations.

## Reproduction

[CI run 53240325427](https://github.com/KaririCode-PHP/dependency-injection/actions/runs/53240325427) ran every check above except coverage and the instruction counts,
which CI does not repeat. Another job ran the same 1,069 tests with PHP 8.5.14 and the lowest dependencies, and all pass.

Coverage of the lines ran on the same revision with PHP 8.4.29 and PCOV. The domain is `src/Core`.
The instruction counts of 5.4.1 and of this revision ran on one machine, in containers without network, with PHP 8.4.29 and the
Valgrind of Debian.

The record of the 5.4.1 patch is [QD-V4110-PATCH-541](QD-V4110-PATCH-541.md).

## Not automated

Two gates wait for a reviewer, and are **open** for 5.5.0:

- **G2, the content:** C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6).
- **G3:** a manual review for P0 issues.

The corrections since 5.4.1 were written or integrated by an AI agent (Claude), which does not review its own work. G4 is met:
`composer.json` declares both levels, and the conformance tests check it. The review of 5.4.0 is in
[its record](https://github.com/KaririCode-PHP/dependency-injection/blob/v5.4.0/docs/quality/QD-V4110-COMPLIANCE.md); it does not cover what changed since.
