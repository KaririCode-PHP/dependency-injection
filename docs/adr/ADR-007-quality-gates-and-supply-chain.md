# ADR-007: Quality Gates and Supply Chain for Spec V4.3.3

**Status:** Accepted; superseded by ADR-008 (2026-11-27) in how the tools are installed and run, and in the lock file
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

Spec V4.3.3 §29 makes these release conditions: G1 (`phpstan`, `cs-check`,
`complexity`, `test`, `infection`, `test-conformance`, `psalm`,
`security`), G4 (`extra.kariricode.arfa`, `.asvs` and `.spec`), G6
(security); §19 adds mutation testing (MSI ≥ 80) and property-based tests;
§32 asks for a committed `composer.lock`, an SBOM, signed tags and CI
actions pinned by commit SHA. The project structure (§29) keeps
`phpunit.xml.dist`, `phpstan.neon` and `psalm.xml` at the root.

The earlier draft followed KaririCode Devkit, which generates those files
under `.kcode/` and flags root configuration as redundant. When Devkit and
the Specification disagree on component tooling, the Specification
prevails.

## Decision

| Gate | Implementation | Pass criterion |
|---|---|---|
| `composer phpstan` | PHPStan 2.2, level max, on src, tests, tools and benchmarks | 0 errors |
| `composer psalm` | Psalm 6.19, error level 1, on src | 0 errors |
| `composer cs-check` | PHP-CS-Fixer `@PER-CS3.0` (+ risky, PHP 8.4 migration) | 0 files to fix |
| `composer complexity` | `tools/complexity.php` on the AST (nikic/php-parser) | cyclomatic ≤ 10, cognitive ≤ 15, nesting ≤ 3, parameters ≤ 4 |
| `composer test` | PHPUnit 12.5, Unit and Integration | green; risky, warnings, notices and deprecations fail |
| `composer test-conformance` | `tests/Conformance/ArfaConformanceTest.php` | every §29.2 rule on every type |
| `composer infection` | Infection 0.35 | MSI and covered MSI ≥ 80 |
| `composer security` | `composer validate --strict`, `composer audit`, `tools/secret-scan.php` | clean |
| `composer sbom` | `tools/sbom.php`, CycloneDX 1.5 from `composer.lock` | written |

- Complexity: cognitive complexity follows SonarSource's rules; constructors
  of `final readonly` classes and attributes are exempt from the parameter
  budget (data carriers); more than 10 public methods is a soft warning,
  accepted for `Container` (its API is the container contract plus
  registration helpers) and `BindingRegistry`. The baseline starts empty.
- PER-CS: PHP-CS-Fixer has no 3.1 set; the 3.0 set already applies the 3.1
  points that E-045/E-046 name (`fn(` without a space, a blank line after
  the namespace, no line limit), including in generated code.
- CI: `.github/workflows/ci.yml`, `permissions: contents: read`, checkout
  without persisted credentials, actions pinned by SHA (verified with
  `git ls-remote` on 2026-10-01): checkout v7.0.1, setup-php 2.37.2,
  upload-artifact v7.0.1, dependency-review-action v5.0.0.
- Lock file: committed once kariricode/contract 2.11.0 is on Packagist; a
  lock resolved against a local path repository would break every install.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep Devkit as the only toolchain | conflicts with §29's project structure; the Specification prevails |
| Cognitive complexity through a PHPStan extension | one more dependency; the AST tool already walks every method |
| Actions pinned by tag | tags can be moved (CVE-2025-30066, tj-actions/changed-files) |

## Consequences

### Positive

- Every gate runs locally with the same commands CI uses.
- The conformance suite fails on each rule it checks (verified by planting
  six violations).

### Negative

- Six development dependencies instead of one.
- The QD stays PENDING until the first CI run, the lock file and a signed
  tag exist.

## ARFA 1.3

Not affected: the decision concerns delivery.

## References

- KaririCode Spec V4.3.3 §13, §19, §29, §32; E-045, E-046.
- Campbell, G. A. (2017). *Cognitive Complexity*. SonarSource.
- OWASP CycloneDX Specification 1.5.
- GitHub Docs, "Security hardening for GitHub Actions" (pin actions to a full-length commit SHA).
