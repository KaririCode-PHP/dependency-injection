# Documentation — kariricode/dependency-injection

```text
Container ──► Binding model (ADR-003) ──► Resolution and errors (ADR-004)
    │                                          │
    ├── Lazy ghosts (ADR-001)                  ├── Contract 2.11 alignment (ADR-005)
    ├── Compiled definitions (ADR-002)         ├── Events for P5 (ADR-006)
    │                                          ├── Exception bases, DiCode (ADR-009)
    │                                          └── One rule per constructor, typed data (ADR-010)
    ├── Discovered services as one batch (ADR-011)
    ├── Graph checked before compiling (ADR-012)
    ├── Direct compiled services and Fibers (ADR-013), built in place (ADR-015)
    ├── Container of an application (ADR-014)
    └── Delivery: gates and supply chain (ADR-007), toolchain (ADR-008)
```

| Document | Topic |
|---|---|
| [SPEC-001](spec/SPEC-001-dependency-injection.md) | Architecture, contracts, error model, conformance, gates, performance |
| [ADR-001](adr/ADR-001-native-lazy-objects.md) | PHP 8.4 native lazy ghosts |
| [ADR-002](adr/ADR-002-compiled-container.md) | Ahead-of-time compiled definitions by composition |
| [ADR-003](adr/ADR-003-immutable-binding-graph.md) | Immutable binding graph and explicit override |
| [ADR-004](adr/ADR-004-psr11-errors-and-cycle-guard.md) | PSR-11 error semantics and the cycle guard |
| [ADR-005](adr/ADR-005-contract-2.11-alignment.md) | kariricode/contract 2.11: BindableContainer, providers, exception families |
| [ADR-006](adr/ADR-006-observability-events.md) | P5 through PSR-14 events |
| [ADR-007](adr/ADR-007-quality-gates-and-supply-chain.md) | Spec V4.3.3 gates and supply chain |
| [ADR-008](adr/ADR-008-toolchain-through-kcode.md) | The toolchain through KaririCode Devkit, with the root configs |
| [ADR-009](adr/ADR-009-exceptions-and-the-di-code-block.md) | Exceptions on the kariricode/exception bases, codes in `DiCode` |
| [ADR-010](adr/ADR-010-specification-4.8.1-failures-and-lanes.md) | Specification 4.8.1: one rule per named constructor, typed failure data, two lane modes |
| [ADR-011](adr/ADR-011-discovered-services-are-one-batch.md) | Discovered services are checked as one batch |
| [ADR-012](adr/ADR-012-graph-checked-before-compiling.md) | The graph is checked before it is compiled |
| [ADR-013](adr/ADR-013-direct-compiled-services-and-fibers.md) | Compiled services build each other, and Fibers share a container |
| [ADR-014](adr/ADR-014-the-container-of-an-application.md) | The container of an application: scanned, or compiled by container:compile |
| [ADR-015](adr/ADR-015-compiled-services-are-built-in-place.md) | Compiled services are built in place, and a boot creates what a request uses |
| [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md) | Gate results of 5.4.0 against Specification 4.11.0 |
| [QD-V480-COMPLIANCE](quality/QD-V480-COMPLIANCE.md) | Measured gate results against Specification 4.8.1, with the version they belong to |
| [QD-V4103-MAINTENANCE](quality/QD-V4103-MAINTENANCE.md) | Measurements of the code that follows 5.3.2 |
| [QD-V460-COMPLIANCE](quality/QD-V460-COMPLIANCE.md) | Measured gate results against Specification 4.6 |
| [QD-V433](quality/QD-V433-COMPLIANCE.md) | Quality declaration, with its status |
