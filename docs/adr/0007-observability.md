---
project_slug: shard-manager
doc_slug: adr_0007_observability
doc_type: adr
applicable_roles: [architect, developer, operator, consumer]
version: 1
summary: "Introduce structured observability across the bundle's runtime hot paths via PSR-3 logging and Symfony EventDispatcher. Emit named events for shard resolution, connection acquisition, and cache hit/miss. Logger and EventDispatcher injection is OPTIONAL (null-object fallback when not provided). Non-breaking addition."
source_artifacts:
  - src/Context/ShardContext.php (withShard hot path)
  - src/Resolver/ShardResolver.php (resolveShardId hot path)
  - src/Resolver/CachedShardResolver.php (cache hit/miss; per DE-015)
  - src/Manager/ShardConnectionManager.php (getConnectionForShard hot path)
  - src/Finder/ShardedFinder.php (find() hot path; per DE-017)
  - composer.json (psr/log is a transitive dep; symfony/event-dispatcher-contracts is also transitive)
  - docs/ROADMAP.md::Cross-Cutting Track Anchors (Observability track)
tags: [adr, wave_7, observability, psr_3, event_dispatcher, non_breaking, opt_in, structured_events]
---

# ADR-0007: Observability — PSR-3 logging + Symfony EventDispatcher

## Status

Accepted. Implementation follow-up filed at
`Issues/open/developer/DE-020_observability.md`. Approval date: 2026-07-21.

## Date

2026-07-21

## Authors

- architect (decision + ADR + scope expansion)
- developer (implementation, DE-020)

## Context

`docs/ROADMAP.md::Cross-Cutting Track Anchors` lists "Observability" as
architect-owned and "Logging" as developer-owned, but neither has shipped any
concrete artifact. The bundle's runtime hot paths emit no structured events and
no PSR-3 log lines:

- `ShardResolver::resolve` — no log line, no event.
- `ShardContext::withShard` — no log line, no event.
- `ShardConnectionManager::getConnectionForShard` — no log line, no event.
- `CachedShardResolver` (per ADR-0002 + DE-015) — cache hit/miss is invisible.
- `ShardedFinder::find` (per ADR-0004 + DE-017) — per-shard query duration and
  row count are invisible.

Three concrete gaps:

1. **Production debugging is limited to stack traces.** When a shard-resolution
   issue surfaces in production, there is no record of which strategy was
   chosen, which cache key was used, or how long the resolver took.
2. **Performance analysis requires consumer-side instrumentation.** Cache hit
   rate, per-strategy resolve cost, connection-acquisition latency — all
   require consumers to wrap bundle calls themselves.
3. **Observability dashboards cannot ingest shard events.** Grafana / Datadog
   / OpenTelemetry pipelines expect structured events or log lines, not
   direct stack-trace parsing.

Wave 7 of the roadmap is the observability wave. It introduces structured events
and PSR-3 logging across the bundle's runtime hot paths.

## Decision

Introduce structured observability via two parallel channels:

1. **PSR-3 logging** (`Psr\Log\LoggerInterface`) — log lines with structured
   context at named levels.
2. **Symfony EventDispatcher events** (`Symfony\Contracts\EventDispatcher\EventDispatcherInterface`)
   — typed event objects that consumers can subscribe to.

Both channels are **OPT-IN via dependency injection** with a `NullLogger` /
`null` event dispatcher fallback when not provided. Existing consumers see no
behavior change.

### Concrete properties

#### Channel 1 — PSR-3 logging

| Component | Event | Level | Message |
|---|---|---|---|
| `ShardResolver::resolveShardId` | resolution | `DEBUG` | `Resolved shard '<id>' for <FQCN> via strategy '<name>'` with context `{fqn, strategy, cache_hit, duration_us}` |
| `ShardResolver::resolveShardIdFromCriteria` | resolution | `DEBUG` | same as above |
| `ShardResolver::resolveShardIdFromId` | resolution | `DEBUG` | same as above |
| `ShardContext::withShard` | context-switch | `DEBUG` | `Entering shard '<id>' context (callback=<type>)` with context `{shard_id, callback_type, duration_us}` |
| `ShardContext::withEntity` | context-switch | `DEBUG` | `Entering shard '<id>' context for entity <FQCN>` |
| `ShardConnectionManager::getConnectionForShard` | connection | `DEBUG` | `Acquired connection for shard '<id>' (duration_us=<n>)` |
| `ShardConnectionManager::getConnectionForShard` (missing shard) | connection | `WARNING` | `Connection requested for unknown shard '<id>'` |
| `CachedShardResolver` | cache-hit | `DEBUG` | `Cache hit for <FQCN>` |
| `CachedShardResolver` | cache-miss | `DEBUG` | `Cache miss for <FQCN>; resolving via wrapped resolver` |
| `ShardedFinder::find` | fan-out | `INFO` | `Fan-out starting across <N> shards: <shard_id_list>` with context `{shard_count, scenario}` |
| `ShardedFinder::find` | per-shard | `DEBUG` | `Query on shard '<id>' returned <N> rows (duration_us=<n>)` |
| `ShardedFinder::find` (failure) | fan-out-failure | `ERROR` | `Fan-out failed on shard '<id>'` |

PSR-3 levels map to the standard `debug < info < notice < warning < error <
critical < alert < emergency` ladder. Production-grade log shippers (Monolog,
slog) consume these levels directly.

#### Channel 2 — EventDispatcher events

| Event class | Fired from | Carries |
|---|---|---|
| `Elrise\Bundle\DoctrineShardManager\Event\ShardResolvedEvent` | `ShardResolver::*` | `fqn`, `strategy`, `shardId`, `cacheHit`, `durationUs` |
| `Elrise\Bundle\DoctrineShardManager\Event\ContextEnteredEvent` | `ShardContext::*` | `shardId`, `callbackType`, `durationUs` |
| `Elrise\Bundle\DoctrineShardManager\Event\ConnectionAcquiredEvent` | `ShardConnectionManager::*` | `shardId`, `durationUs` |
| `Elrise\Bundle\DoctrineShardManager\Event\FanOutStartedEvent` | `ShardedFinder::*` | `shardCount`, `shardIds` |
| `Elrise\Bundle\DoctrineShardManager\Event\FanOutShardCompletedEvent` | `ShardedFinder::*` | `shardId`, `rowCount`, `durationUs` |
| `Elrise\Bundle\DoctrineShardManager\Event\FanOutFailedEvent` | `ShardedFinder::*` | `shardId`, `phase`, `cause` |

Each event is a `final readonly` class implementing
`Symfony\Contracts\EventDispatcher\Event` (or extending a small bundle-defined
`AbstractShardEvent` base class). All event classes are PSR-3-context-friendly:
each exposes a `getLogContext(): array` method that returns a structured array
suitable for `LoggerInterface::debug($message, $event->getLogContext())`.

#### Injection pattern

Both `LoggerInterface` and `EventDispatcherInterface` are injected via the
constructor:

```php
public function __construct(
    private ShardConnectionManager $connectionManager,
    private ?LoggerInterface $logger = null,
    private ?EventDispatcherInterface $eventDispatcher = null,
) {}
```

The `?` makes both **optional with default `null`**. Inside each hot path, a
null-check + `NullLogger`/`null` short-circuit keeps the zero-config path
zero-overhead. Tests can pass `null`; production wiring injects Monolog-backed
loggers and Symfony's event dispatcher.

#### Backward compatibility

This is a **non-breaking additive change**:

- No existing constructor signatures change (new parameters have defaults).
- No existing public-method signatures change.
- No existing public-method behavior changes (logging is best-effort and
  non-blocking; event dispatch is best-effort and non-blocking).
- A consumer who does not wire a logger or event dispatcher sees identical
  behavior to today.

### Out of scope (deferred)

- **OpenTelemetry / distributed tracing** — out of scope. Filed as a future
  ADR if a consumer requests it; the EventDispatcher channel is a step in
  that direction (consumers can subscribe with an OpenTelemetry-instrumented
  listener).
- **Metrics emission** (counters, histograms) — out of scope for v1. The
  EventDispatcher channel is a foundation; a future ADR may add a `MetricsCollector`
  parallel channel.
- **Audit log strategy** — out of scope (separate `Logging` track in
  `docs/ROADMAP.md::Cross-Cutting Track Anchors`).

## Alternatives

### A. Mandatory logger / event dispatcher injection

Forces all consumers to wire a logger. Rejected: too disruptive; existing
consumers would break on minor version bump.

### B. Only PSR-3 logging (skip EventDispatcher)

Half-measure. Rejected: events enable richer consumer-side subscriptions (e.g.,
OpenTelemetry, custom dashboards) that PSR-3 strings cannot drive cleanly.

### C. Only EventDispatcher (skip PSR-3 logging)

Half-measure. Rejected: log shipping is the cheapest observability channel for
operators; consumers should not have to wire an EventDispatcher just to get
log lines.

### D. Use a bundle-internal event system (not Symfony contracts)

Re-invents the wheel. Rejected: Symfony's `EventDispatcher` is already a
transitive dep via `symfony/framework-bundle: 7.2.*`; consumers expect Symfony
events.

### E. Make logger/events blocking (fail-fast on log errors)

Rejected: observability MUST NOT take down the application. If Monolog is
misconfigured, shard resolution must still succeed.

## Consequences

Positive:

- Production debugging gets structured events and log lines.
- Performance analysis is enabled at the bundle level (cache hit rate, per-strategy
  cost, connection-acquisition latency).
- Observability dashboards can subscribe to bundle events without bundle code
  changes.
- Both channels are optional — zero-config consumers see no behavior change.

Negative:

- Five new event classes (six if `AbstractShardEvent` base is added) increase
  the public surface area. Mitigation: each event class is `final readonly`,
  documented in `docs/components/events.md`, and versioned with the bundle.
- The optional injection pattern uses nullable parameters, which phpstan
  level 6 may flag. Mitigation: explicit `@param LoggerInterface|null`
  docblocks; the phpstan baseline (per ADR-0006) handles any remaining
  edge cases.
- `psr/log` and `symfony/event-dispatcher-contracts` are already transitive
  deps, so this ships with no new runtime dependencies.

## Follow-up

- Implementation: `Issues/open/developer/DE-020_observability.md` (single bounded
  commit per `docs/agent_context/TASK_PLANNING_GUIDE.md`).
- Future ADR (Wave 7+): OpenTelemetry integration — adds an
  OpenTelemetry-instrumented event listener as a recommended add-on.
- Future ADR (Wave 7+): metrics emission — counters and histograms as a
  third observability channel.

## Cross-References

- `src/Context/ShardContext.php` (withShard hot path; emit point)
- `src/Resolver/ShardResolver.php` (resolveShardId hot path; emit point)
- `src/Resolver/CachedShardResolver.php` (cache hit/miss; emit point)
- `src/Manager/ShardConnectionManager.php` (getConnectionForShard; emit point)
- `src/Finder/ShardedFinder.php` (find() fan-out; emit point)
- `composer.json` (existing transitive deps: `psr/log`, `symfony/event-dispatcher-contracts`)
- `docs/ROADMAP.md::Cross-Cutting Track Anchors` (Observability track anchor)
- `docs/ROADMAP.md::Wave 7 — Observability` — this ADR's roadmap slot
- `Issues/open/developer/DE-020_observability.md` — implementation follow-up
- `Issues/open/architect/AR-008_observability.md` — origin proposal (now closed)
