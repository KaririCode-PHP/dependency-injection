# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

Report vulnerabilities privately, through GitHub's
[security advisories](https://github.com/KaririCode-PHP/dependency-injection/security/advisories/new)
or to [security@kariricode.org](mailto:security@kariricode.org), not in a public issue. Include the affected version, a description and, if possible,
a reproduction.

Supported version: the latest 5.x release.

Security-relevant behaviour of this package:

- compiled definitions never contain `instance()` values, which often hold
  secrets;
- exception messages and failure events never copy a foreign exception's
  message (Spec V4.3.3 E-047);
- generated code is syntax-checked and written atomically;
- a scoped service is refused (3120) while its scope is not active, and a
  scope that one Fiber began is not visible to another;
- a shared service is not given one that belongs to a scope (3122), so that it
  does not carry the data of one request to the next. What a factory or a
  constructor asks the container for by itself is for the application to check.

The existing defensive controls can be executed as a dedicated gate with
`kcode test --group=fail-closed` (Specification §24.2). The group selects
negative resolution, scope, compilation and telemetry controls, together with
verification that runtime-only values are not emitted.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supply chain

- Runtime dependencies: `kariricode/contract` (shared interfaces),
  `kariricode/exception` (the bases of the exceptions), `psr/container`,
  `psr/event-dispatcher` and the PHP extension tokenizer. The application installs
  `kariricode/class-discovery` and `kariricode/console` for the bridge and the commands
  that need them.
- `composer.lock` and `devkit.lock` are committed. `composer security` audits the
  runtime and the toolchain, scans the tree for secrets and runs the fail-closed tests.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build artifact.
- CI checks the SHA-256 of KaririCode DevKit before it runs, pins every action by its
  full commit SHA and runs the dependency review on pull requests.
- Each release is a signed tag (Specification 4.11.0 §32.2).

## ASVS 5.0 requirement map

The target is level 2 (`extra.kariricode.asvs`). ASVS verifies applications, so each
row names what the package does toward a requirement and what stays with the
application. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.3.2 no dynamic code from input | 1 | the compiled container is generated from the frozen graph only: ids, class names and default values are written as `var_export` literals, class and namespace names are checked as identifiers (3131), and the code is parsed (`token_get_all(TOKEN_PARSE)`) before it is written; nothing is `eval`ed | compile at build time and deploy the file read-only | `rejectsInvalidClassAndNamespaceNames`, `reservedWordClassNameIsCaughtByTheSyntaxCheck`, `outputIsDeterministicAndParseable` |
| V14.2.2 sensitive data in server-side caches | 2 | `instance()` values, which often hold secrets, are never written to the compiled file: such bindings stay runtime-only | — | `runtimeOnlyDefinitionsAreListed` |
| V15.1.2 SBOM | 2 | `composer.lock` committed; `composer sbom` writes CycloneDX 1.5; `composer security` audits both locks and scans for secrets | keep the application's own inventory | CI, `composer sbom` |
| V15.2.2 resource-demanding functionality | 2 | circular dependencies through autowiring, factories and aliases fail with `CircularDependencyException` instead of recursing; a failed resolution releases the guard | — | `detectsCyclesThroughAutowiring`, `detectsCyclesThroughFactories`, `detectsCyclesThroughAliases`, `aCycleThroughAFactoryIsDetectedAtRunTime`, `aFailedResolutionReleasesTheCycleGuard` |
| V16.2.5 sensitive data in logs | 2 | `ResolutionFailed` carries the error code and the exception class, never a message, so a listener cannot copy a factory's data into telemetry | — | `anUnknownIdIsReportedAsNotFound`, `aNestedFailureIsReportedOnceForTheRequestedId` |
| V16.5.1 generic error messages | 2 | exception messages never copy a foreign exception's message (E-047); the cause stays reachable as `getPrevious()` | answer clients without exception messages | `foreignMessagesAreNotCopied` |
| V16.5.3 fail securely | 2 | the compiled file is written to a temporary file and renamed, so a failed or partial write never replaces the previous file | — | `compileWritesAtomicallyIntoNewDirectories`, `parentPathThatIsAFileIsRejectedWithoutWarnings` |
