# Component: `ShardConfigConverter`

## Purpose

Snake-case to camelCase key normalizer used to bridge YAML config (which uses snake_case per
Symfony convention) with the PHP DTO constructors (which use camelCase per PHP convention).

## Inputs / Outputs

| Method | Input | Output |
|---|---|---|
| `normalizeKeys(array $config): array` | YAML-shaped array | Recursively re-keyed array with camelCase keys |

## Configuration

Stateless utility. No DI registration. Used by `ShardConfigFactory`.

## Invariants

- `I-CC1` — Pure function: no side effects, deterministic on same input.
- `I-CC2` — Non-string keys are preserved unchanged (numeric keys, integer indices).

## Failure Modes

None expected under normal use. Pure array transformation.

## Related Contracts

- `docs/components/config-dto.md` — output consumers.

## Source

- `src/Config/ShardConfigConverter.php`
