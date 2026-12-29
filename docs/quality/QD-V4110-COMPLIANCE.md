# QD-V4110-COMPLIANCE: kariricode/dependency-injection

For the 5.4.1 corrective patch, see [QD-V4110-PATCH-541](QD-V4110-PATCH-541.md).

Quality record of version 5.4.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`bb4840f18`](https://github.com/KaririCode-PHP/dependency-injection/commit/bb4840f18c733561ac1dd20029d1ac4fc83a597d),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 270 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 335 methods within the budgets, 1 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 49 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | dependency-injection: 27,792,085 opcache (-7.87%), 17,317,365 jit (-7.60%); compiled-container: 38,410,800 opcache (-8.64%), 37,268,700 jit (-8.88%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 986 tests, 8,115 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.29% (1,403 of 1,413), domain 99.18% (1,091 of 1,100); branches: 97.30% (1,334 of 1,371), domain 97.00% (1,166 of 1,202); counted on a copy of `src/` in which the 48 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist (a lower bound: 1 test that Xdebug cannot follow in a useful time left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 89%, 1,815 mutants, 195 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 408 tests, 2,222 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 30 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 43 run, 9 illustrative | pass |

Complexity accepts 1 legacy breach (§13.2), listed in `tools/complexity-baseline.json`:

- `Binding::__construct` (parameters): The value object of one registration: five promoted fields and the tag list, which the constructor stores deduplicated, so it cannot be promoted; callers build it through bind(), singleton(), scoped() and the with*()/as*() transformations.

## Reproduction

[CI run 52423308822](https://github.com/KaririCode-PHP/dependency-injection/actions/runs/52423308822) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`. Xdebug 3.4.5 had one correction there, a bounds check that it lacks when a generator resumes and without which it can end the process.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`c5bef5b02e16622933a21d923ae9c225248f96a7`. The reviewer is an AI agent (Claude) that wrote
none of the changes, apart from the wording of the corrections it asked for. Another such agent had
reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | Earlier reviews compared the README, the changelog, SECURITY.md and the docblocks with the code, the last of them at commit e316820, and that acceptance stands. This review read the one later commit, which changes documents, the accepted version of kariricode/exception and the tools, but no code of the package, and read the 5.4.0 section of the changelog as a user who upgrades. With the corrections of this review it also names what make() refuses since 5.4.0 and the version of Console that container:compile needs. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect is known at this commit, and no code has changed since the earlier reviews accepted it. This review drew 10,000 random service graphs with aliases, decorators, scopes, tags, lazy services and factories, and put the same 500,000 questions to the compiled container and to the one that is not compiled: every object and every failure was the same. 1,500 more graphs that version 5.3.2 had compiled gave the same answers with the code of this commit, so nobody has to compile again. |
| G4: the declared levels have evidence | Accepted | The earlier review compared the ASVS table in SECURITY.md with the code and its tests, and no row and no declared level has changed since; the one addition, the times in which a vulnerability is corrected, is a decision of the owner. This review checked that every test named as evidence exists, and ran the fail-closed tests and the conformance tests that check the declaration of ARFA 1.3 level 1 and ASVS 5.0 level 2. |

The decision covers the commits after that revision as well: they add 20 corrections of documents in the reviewer's own words and this record,
and change nothing else.

This review ran on PHP 8.4.21 from the command line; static analysis, coverage, mutation tests and instruction counts are those of CI. In a compiled container make() takes about one microsecond more than in 5.3.2, and its first call in a process more than that, because it now reads the compiled bindings. Factories, instance() values and closure contextual bindings are never compiled, so an application binds them at each boot; missingRuntimeBindings() names the ones that are missing. Three follow-up points are kept in a public issue.
