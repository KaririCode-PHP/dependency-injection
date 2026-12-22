# QD-V480-COMPLIANCE: kariricode/dependency-injection

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of the pull request of the release at `e5ed628cfd3bf7739cd28fe081b02af9371d0e10`
(2026-12-22), [run 51089506095](https://github.com/KaririCode-PHP/dependency-injection/actions/runs/51089506095), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 5.2.1; whose code is that of this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 159 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 288 methods within the §13 budgets of the Specification 4.8.0; 2 accepted breaches, 1 of them on a hot path | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 48 file(s) in 61 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | dependency-injection 30,296,837 (opcache) and 18,763,388 (jit), compiled-container 50,518,591 and 43,207,133 instructions per steady pass, PHP 8.4.28, +0.00%, +0.21%, +0.21% and +0.42% of the baseline of 5.2.0 (local run; ADR-010, ADR-013) | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 724 tests, 6947 assertions, on PHP 8.4 and on PHP 8.5 with the lowest dependencies | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 89%, mutation code coverage 99%, 138 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 9 examples: 0 passed, 0 failed, 9 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. Complexity accepts two breaches of the §13 budgets, listed in `tools/complexity-baseline.json`: a legacy one (§13.2) and `Container::resolve()`, the hot path of the lane `compiled-container` (§13.5; ADR-013). It warns that `BindingException` has 26 public methods, over the soft budget of 10, until 6.0.0 gives each failure its own class (ADR-010). `psalm.xml` suppresses `MixedAssignment` (see the file).

The warning of `kcode spec:check` says that kcode 1.9.0 checks against the
4.8.0 manifest it bundles while the component declares 4.8.1, a patch that
changes no rule (E-093). The PER-CS rule set takes its canonical name,
`@PER-CS3x0`, which clears the second warning of the run.

## Reproduction

CI repeats every row above but the instruction counts on each push to `main`
and on each pull request. CI does not install Valgrind: `composer
perf-cachegrind` runs where it is installed, against the baseline in
`tools/quality/devkit-instructions.json` (PHP 8.4.28, OPcache with and
without the JIT; ADR-010).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
