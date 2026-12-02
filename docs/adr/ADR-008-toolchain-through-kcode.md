# ADR-008: Quality Gates through KaririCode Devkit, with the Root Configs

**Status:** Accepted; amended 2026-12-02 (KaririCode Devkit 1.3.1); supersedes ADR-007 in how the tools are installed and run, and in the lock file
**Date:** 2026-11-27
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

ADR-007 kept the gates of Spec V4.3.3 §29 but installed the tools through
`require-dev`, measured cognitive complexity with the package's own AST
tool, and left `composer.lock` uncommitted until kariricode/contract 2.11.0
reached Packagist. It rejected KaririCode Devkit as the only toolchain
because kcode then generated its configs under `.kcode/` instead of the
root files §29 keeps.

Both reasons are gone. kcode 1.2.x runs the configs a component commits
when `devkit.php` sets `'root_configs' => true`, and installs the versions
it pins into `.kcode/` with a lock of its own; kariricode/router,
exception, async-primitives, circuit-breaker, rate-limiter and the
transport packages run their gates this way and share one
`tools/complexity.php`. kariricode/contract 2.11.0 and 2.12.x are on
Packagist.

## Decision

| Item | Before (ADR-007) | Now |
|---|---|---|
| Tools | `require-dev`: PHP-CS-Fixer, Infection, nikic/php-parser, PHPStan, PHPUnit, Psalm | `devkit.php`: PHPUnit 12.5.37, PHPStan 2.3.7 with tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.29.14; no `require-dev` |
| Cognitive complexity | the package's AST tool | the PHPStan rule, over `src`, `tests`, `tools` and `benchmarks` |
| Cyclomatic, nesting, parameters | the package's AST tool | the ecosystem's `kcode complexity` over `src` |
| Parameter exemption | constructors of `final readonly` classes and attributes | constructors of readonly classes whose parameters are all promoted; `Binding::__construct` is in the baseline, because it stores its tag list deduplicated and so cannot promote it |
| Mutation testing | `composer infection` | `composer mutation`, every thread: the tests write compiled containers to uniquely named temporary paths |
| `composer security` | validate, audit, secret scan | the same, auditing both the runtime lock and `.kcode/composer.lock` |
| `composer check` | `composer quality`: every gate but mutation | style, PHPStan, Psalm, complexity, the three suites, mutation |
| `composer.lock` | waiting for the contract on Packagist | committed with the runtime, resolved from Packagist with a clean Composer home; still `export-ignore` |
| Test suites | `Unit`, `Integration`, `Conformance` | `unit`, `integration`, `conformance`, run in random order |

Infection 0.29.14 is on the line kcode suggests (`^0.29`), as in
kariricode/property-inspector.

PHPStan 2.3 reads `@throws NotFound when $id is unknown, ContainerFailure
when building fails` on `BindableContainer::get()` of kariricode/contract
as `NotFound` alone, because the second type sits in the description, and
called three catches in the tests dead. `Container::get()` now declares
what it throws: `NotFoundException` and `DependencyInjectionException`.

CI installs kcode by version and SHA-256 and runs the gates on PHP 8.4,
then the suites on PHP 8.5 with the lowest versions the constraints allow.
Actions are pinned by commit SHA; pull requests run dependency review.

Amended 2026-12-02: the complexity check, the secret scan and the SBOM
run from KaririCode Devkit 1.3.1 (`kcode complexity`, `kcode secret:scan`,
`kcode sbom`), which ships them since 1.3.0. The copies in `tools/` are
gone, `tools/complexity-baseline.json` lists the accepted breaches, CI
pins kcode 1.3.1 by version and SHA-256, and the tool versions pinned in
`devkit.php` do not change.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the tools in `require-dev` | their dependencies would enter the component's lock and audit surface, and versions would drift between components |
| Keep the package's own complexity tool | the shared checker makes the budgets read the same in every component; the cognitive rule moves to PHPStan, which already walks every method |
| Promote the tag list of `Binding` to drop the baseline entry | the constructor deduplicates the tags before storing them, which a promoted readonly property cannot do |

## Consequences

### Positive

- The same gates, with the same commands, as the other components.
- The cognitive rule now reaches the tests; the documentation reference
  test moved its per-document work into a helper to stay within it.

### Negative

- `composer install` alone does not bring the tools; contributors install
  kcode once (CONTRIBUTING.md).
- The contract's docblock still misleads analysers; the fix belongs in
  kariricode/contract (`@throws NotFound|ContainerFailure`).

## ARFA 1.3

Not affected: the decision concerns delivery.

## References

- KaririCode Spec V4.3.3 §13, §19, §29, §32.
- ADR-007 (the gates and their budgets).
- kariricode/circuit-breaker ADR-005 and kariricode/async-primitives ADR-008 (the same move).
- KaririCode Devkit 1.3.1: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.1
