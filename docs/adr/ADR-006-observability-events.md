# ADR-006: Observability through PSR-14 Events

**Status:** Accepted
**Date:** 2026-10-01
**Authors:** Walmir Silva <walmir.silva@kariricode.org>

## Context

ARFA 1.3 Level 1 requires P1, P4 and P5 (Spec V4.3.3 §4). P5 is formally
`∀ op: ∃ trace ∧ ∃ metrics ∧ ∃ structured_log ∧ ∃ profile` (E-038). The
container only exposed diagnostic accessors, so the P5 claim in earlier
drafts did not hold.

The ecosystem already reports through events: CircuitBreaker, RateLimiter
and Authorization emit events, and kariricode/observability turns
events into traces, metrics and logs. kariricode/contract 2.11 keeps a
metrics port out of scope until one pattern is chosen.

### Prior Art

- PHP-FIG PSR-14 (event dispatcher).
- Symfony EventDispatcher; OpenTelemetry instrumentation libraries, which
  observe frameworks through their hooks.

## Decision

- `new Container(?EventDispatcherInterface $events = null)` and
  `Container::fromCompiled($definitions, $events)`.
- `ServiceResolved(string $id, int $nanoseconds)` after every build that
  passed the resolution guard (bindings, auto-wiring, compiled definitions,
  scoped hits); cached singletons and `instance()` values are lookups and
  are not reported. The duration comes from `hrtime()` and includes
  dependencies.
- `ResolutionFailed(string $id, int $code, string $exception)` once per
  failing `get()`, for the outermost call only. It carries the code and the
  exception class, never the message, so telemetry cannot leak data from a
  failing factory (E-047).
- With no dispatcher the container does not read the clock: the nullsafe
  dispatch skips argument evaluation, and the outermost-failure check runs
  on the error path only.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| PSR-3 logger inside the container | a log line per build is noise; events let the consumer choose logs, metrics or spans |
| AsyncHelper's `MetricsCollector` | a second pattern; the contract has not chosen one |
| Report every `get()`, cache hits included | doubles dispatch cost on the hottest path for no diagnostic value |
| Depth counter to find the outermost failure | measured: +22 ns on every cached-singleton `get()` (51 → 73 ns); the empty guard gives the same answer on the error path only |

## Consequences

### Positive

- Build latency per service and failures by code become metrics and spans
  in kariricode/observability without coupling the two packages.
- No cost without a dispatcher: cached singleton 50–55 ns as before
  (SPEC-001 §10).

### Negative

- Profiling (the fourth signal) comes from the runtime profiler; the events
  give per-service build time only.
- A listener that throws propagates out of `get()` (PSR-14 semantics).

## ARFA 1.3

P5, Level 1.

## References

- KaririCode Spec V4.3.3 §3 (P5), §4, E-038, E-047.
- PHP-FIG PSR-14 — https://www.php-fig.org/psr/psr-14/
- kariricode/contract 2.11.0, SPEC-001 "Out of Scope" (metrics port).
