# Contributing to kariricode/dependency-injection

## Setup

```bash
composer install
composer quality     # cs-check, phpstan, psalm, complexity, test, test-conformance, security
composer infection   # mutation testing; needs pcov or Xdebug
```

Until kariricode/contract 2.11.0 is on Packagist, install with a path
repository that points at a checkout of the contract.

## Gates (KaririCode Spec V4.3.3 §29.1)

| Script | Passes when |
|---|---|
| `composer phpstan` | level max, 0 errors |
| `composer psalm` | level 1, 0 errors |
| `composer cs-check` | no file to fix (PER Coding Style) |
| `composer complexity` | cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3, parameters ≤ 4 |
| `composer test` / `composer test-conformance` | green |
| `composer infection` | MSI ≥ 80 |
| `composer security` | valid manifest, no advisories, no secrets |

Update `docs/quality/QD-V433-COMPLIANCE.md` when a gate result changes.

## Rules (ARFA 1.3 Level 1 · Spec V4.3.3)

- `declare(strict_types=1)`; one symbol per file; concrete classes `final`;
  value objects, events and attributes `final readonly`; enums pure.
- No `*Interface`, `*Manager`, `*Helper`, `*Util` names; no
  `toArray()`/`fromArray()`/`jsonSerialize()`; no zero-argument `getX()` or
  `setX()`; no static properties; no property hooks; inheritance depth ≤ 2.
- Every type docblock states its role, `Preconditions:`, `Thread-safety:`,
  `Side effects:`, an `Example:`, references and `@since`.
- Exceptions: named factories only; one kariricode/contract family per
  exception; codes in 3100–3169; messages without user data (E-047).
- Lookups that may miss are `find()` (null); `get()` throws (E-036).
