# Contributing to kariricode/dependency-injection

## Setup

```bash
composer install     # the runtime, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of the runtime and toolchain locks, secret scan, fail-closed tests
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`)
installs the tools and runs this repository's configs (ADR-008). Install
once the release that `.github/workflows/ci.yml` pins by version and SHA-256.
Mutation testing needs pcov or Xdebug.

## Gates (KaririCode Spec V4.11.0 §29.1)

| Script | Passes when |
|---|---|
| `composer phpstan` | level max, 0 errors, cognitive complexity ≤ 15 per method |
| `composer psalm` | level 1, 0 errors |
| `composer cs-check` | no file to fix (PER Coding Style) |
| `composer complexity` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 (`tools/complexity-baseline.json` may only shrink) |
| `composer test` / `composer test-conformance` | green |
| `composer mutation` | MSI ≥ 80 |
| `composer security` | valid manifest, no advisories, no secrets, fail-closed tests green |

The last step of `composer security`, `kcode test --group=fail-closed`, runs the
tests that inject a fault and expect a refusal.

When a gate result changes, update the newest record in `docs/quality/`.

## Rules (ARFA 1.3 Level 1 · Spec V4.11.0)

- `declare(strict_types=1)`; one symbol per file; concrete classes `final`;
  value objects, events and attributes `final readonly`; enums pure, except
  the code table `DiCode`.
- No `*Interface`, `*Manager`, `*Helper`, `*Util` names; no
  `toArray()`/`fromArray()`/`jsonSerialize()`; no zero-argument `getX()` or
  `setX()`; no static properties; no property hooks; inheritance depth ≤ 2.
- Every type docblock states its role, `Preconditions:`, `Thread-safety:`,
  `Side effects:`, an `Example:`, references and `@since`.
- Exceptions: named factories only, behind a private constructor; each
  extends the kariricode/exception base of one family, implements
  `DependencyInjectionException` and carries a `DiCode` case (ADR-009); a
  new code takes the next free number of its range; messages without user
  data (E-047).
- Lookups that may miss are `find()` (null); `get()` throws (E-036).
