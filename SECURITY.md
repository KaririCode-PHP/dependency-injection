# Security Policy

Report vulnerabilities privately, through GitHub's
[security advisories](https://github.com/KaririCode-PHP/dependency-injection/security/advisories/new)
or to walmir.silva@kariricode.org, not in a public issue. Include the affected version, a description and, if possible,
a reproduction.

Supported version: the latest 4.x release.

Security-relevant behaviour of this package:

- compiled definitions never contain `instance()` values, which often hold
  secrets;
- exception messages and failure events never copy a foreign exception's
  message (Spec V4.3.3 E-047);
- generated code is syntax-checked and written atomically.
