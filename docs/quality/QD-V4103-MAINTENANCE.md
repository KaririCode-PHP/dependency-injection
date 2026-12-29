# Dependency Injection maintenance candidate

> This record was written while the version after 5.3.2 was prepared, on the revisions it
> names. It is history: that version was released as 5.4.0, and
> [QD-V4110-COMPLIANCE](QD-V4110-COMPLIANCE.md) holds the gates and the decisions of the release.

The latest published release is 5.3.2 at `65a43e7618f3be338ffd644180db87640ec4ec06`.
Main `82ac9f8f9ab40e4ea62c7dc1413f04bb98bfca23` contains the subsequent
benchmark, test and compiled-boot work. Draft PR #29 starts from that main;
its engineering candidate is `6ae26c5baf2150aabc8b9b4fe99c64417aa6e096`.
The proposed 5.3.3 maintenance version is not yet admitted or published.

## Exact evidence

Local PHP 8.4.29 and admitted DevKit 1.14.2 (PHAR SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`)
checked the source; CI uses the signed DevKit 1.14.0 pin of PR #29.
The package declares Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level
2. The current DevKit checks against Specification 4.10.3; its declaration
warning is retained rather than asserting new conformance.

| Control | Result | Measured |
|---|---|---|
| Hosted CI on engineering candidate | PASS | [52045166366](https://github.com/KaririCode-PHP/dependency-injection/actions/runs/52045166366), three jobs incl. PHP 8.5 lowest dependencies |
| Local tests | PASS | 973 tests, 8,079 assertions |
| Fail-closed controls | PASS | 12 existing cases, 33 assertions, dedicated group |
| Static analysis and coding style | PASS | PHPStan max and Psalm level 1, no errors; style passes |
| Complexity | PASS with historical breach | 335 methods, one existing accepted breach; soft method-count warnings |
| Algorithmic audit | PASS | 49 files, zero findings |
| Documentation | PASS automated only | lint, references, one runnable quickstart and nine labeled illustrations |
| Secret scan and manifests | PASS | zero findings, strict Composer validation |
| Spec checker | PASS with warning | 7 passed, historical declaration warning |
| Hosted mutation (engineering candidate) | PASS score; anomalies disclosed | 1,809 generated, 1,479 killed, 194 escaped, eight uncovered, eight errors, 117 syntax errors and three timeouts; MCC 99%, MSI 88.83%, covered MSI 89.23%. Direct-kill ratio 81.76%; syntax/errors/timeouts are not silently treated as direct test kills. |
| Hosted dependency audit and SBOM (engineering candidate) | PASS | no advisories in runtime and toolchain audits; SBOM 111 components, 209 dependency edges, zero unresolved requirements |

The performance gate has a committed PHP 8.4.28 reference. On PHP 8.4.29,
the unchanged lanes measured 26,691,083 and 16,823,366 instructions for
runtime OPcache/JIT, 36,437,100 and 35,430,275 for compiled OPcache/JIT
against 30,165,386, 18,742,293, 42,043,178 and 40,901,550 respectively.
All measured counts are lower, but the official gate is INCOMPLETE because
the patch runtime differs. No tolerance or baseline changed. The matching
PHP 8.4.28 run remains required.

## Admission limitations

- The docs/test metadata follow-up alters no production source, test
  assertions, dependency constraints, locks, workflow or benchmark.
  Its own CI must pass; prior results are not a new signed admission.
- Review of the six historically multi-code exception classes is governed
  by ADR-010 and the existing exact conformance list. Strict 6.0 requires
  a separate compatibility decision; this increment does not remove catch
  types or imply that the current exception contract meets the strict rule.
- G2 manual content review, G3 independent no-P0 disposition, G5 complete
  antipattern disposition, branch coverage and exact G6 remain pending.
  Owner approval of the security policy and fresh evidence are required.
- Optional Class Discovery integration remains on ^3.2 for development:
  ClassDiscoveryBridge consumes DiscoveryResult::getErrors/getClasses;
  DiscoveredContainer uses AttributeScanner::scanForAttributes.
  No new Class Discovery major compatibility is asserted here.
- No open issues and only PR #29 were observed during this review.
