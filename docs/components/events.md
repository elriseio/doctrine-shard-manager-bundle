---
project_slug: shard-manager
doc_slug: events
doc_type: component
applicable_roles: [developer, fixer, code_researcher]
version: 1
summary: "Structured observability events emitted by hot-path components. Each event is a typed value object with a stable NAME constant and a getLogContext() helper for PSR-3 consumption."
source_artifacts:
  - docs/adr/0007-observability.md (decision document, accepted 2026-07-21)
  - src/Event/*.php (event classes)
  - src/Resolver/ShardResolver.php (resolveShardId emitter)
  - src/Resolver/CachedShardResolver.php (cache hit/miss emitter)
  - src/Manager/ShardConnectionManager.php (switchToShard emitter)
  - src/Context/ShardContext.php (withShard / withEntity emitter)
  - src/Finder/ShardedFinder.php (fan-out emitter)
tags: [events, observability, psr3, event_dispatcher, wave_7]
---

# Component: Events (Wave 7 / DE-020)

## Purpose

Emit typed observability events from hot-path components so consumers can
attach PSR-3 loggers or Symfony EventDispatcher subscribers without coupling
the bundle's runtime to a specific logging implementation. Both channels are
opt-in via dependency injection; the default zero-config path runs the hot
paths without observable side-effects.

## Inputs

| Source | Event | Emitted on |
|---|---|---|
| `ShardResolver::resolveShardId*` | `ShardResolvedEvent` | every resolved shard id (cache miss + cache hit when wrapped by `CachedShardResolver`) |
| `CachedShardResolver::resolveShardId*` | `ShardResolvedEvent` (`cacheHit=true` on hit) | every cache hit / miss |
| `ShardConnectionManager::switchToShard` | `ConnectionAcquiredEvent` | every connection acquisition |
| `ShardContext::withEntity` / `withShard` | `ContextEnteredEvent` | end of every scoped block (callback finished) |
| `ShardedFinder::find` start | `FanOutStartedEvent` | once per `find()` call |
| `ShardedFinder::find` per shard | `FanOutShardCompletedEvent` | after each shard completes (rows yielded) |
| `ShardedFinder::find` failure | `FanOutFailedEvent` | on connection-resolution or query-execution failure (`phase` discriminates) |

## Configuration

```yaml
doctrine_shard:
    observability:
        logger: monolog.logger # PSR-3 service id (nullable)
        event_dispatcher: event_dispatcher # EventDispatcherInterface service id (nullable)
```

Both fields default to `null` (zero-config). When set, the extension wires the
named services into the constructor arguments of `ShardResolver`,
`CachedShardResolver`, `ShardConnectionManager`, `ShardContext`, and
`ShardedFinder`.

## Invariants

- All event classes extend `Elrise\Bundle\DoctrineShardManager\Event\AbstractShardEvent`
  which extends `Symfony\Contracts\EventDispatcher\Event`.
- Each event declares a `public const string NAME` (stable string identifier
  for `EventDispatcher::dispatch` callsites if no object is available).
- Each event provides `getLogContext(): array` for PSR-3 structured logging;
  the base returns `event` and `class`; concrete subclasses merge additional
  fields (`shard_id`, `duration_us`, `cache_hit`, etc.).
- `AbstractShardEvent` is NOT `readonly` because its parent
  `Symfony\Contracts\EventDispatcher\Event` declares a mutable
  `propagationStopped` flag (PHP disallows `readonly` extending non-`readonly`).
  Concrete events are non-`readonly` for the same chain reason; their
  properties are read-only-by-convention via constructor promotion.
- Hot-path emission uses `?->dispatch()` (null-safe operator) when the
  dispatcher is unset, so the zero-config path is allocation-free except
  for the optional log line.
- `ShardResolvedEvent` is emitted by both the wrapped resolver and the
  cache decorator; `cacheHit=true` only appears on the decorator path.

## Failure Modes

- Missing `EventDispatcherInterface`: hot-path short-circuits via
  `?->dispatch()`. No exception, no log line, no allocation.
- Missing `LoggerInterface`: a `Psr\Log\NullLogger` is instantiated in the
  constructor and used for `debug()` calls; this is allocation-free per call
  (NullLogger discards all messages).
- Subscriber throws: Symfony's `EventDispatcher` swallows the exception
  in default configuration; the bundle does not retry. Listeners MUST be
  side-effect-safe.

## Source

- ADR-0007 (`docs/adr/0007-observability.md`)
- `src/Event/AbstractShardEvent.php`
- `src/Event/ShardResolvedEvent.php`
- `src/Event/ContextEnteredEvent.php`
- `src/Event/ConnectionAcquiredEvent.php`
- `src/Event/FanOutStartedEvent.php`
- `src/Event/FanOutShardCompletedEvent.php`
- `src/Event/FanOutFailedEvent.php`
- `src/DependencyInjection/Configuration.php` (`observability` config tree)
- `src/DependencyInjection/DoctrineShardExtension.php`
  (`applyObservabilityWiring`)
- AR-008 (architect decomposition, closed 2026-07-21)