# Component: DI Extension and Bundle

## Purpose

Symfony bundle entrypoint plus the dependency-injection extension that loads `services.yaml` and
exposes typed configuration parameters.

## Bundle

```php
class ElriseDoctrineShardBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
    }

    public function getContainerExtension(): ?ExtensionInterface
    {
        return new DoctrineShardExtension();
    }
}
```

No compiler passes are registered. `build()` is intentionally minimal — extension time is enough.

## Extension

```php
final class DoctrineShardExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('services.yaml');

        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('doctrine_shard.shard', $config['shard']);
        $container->setParameter('doctrine_shard.sharding_configs', $config['sharding_configs'] ?? []);
    }

    public function getAlias(): string
    {
        return 'doctrine_shard';
    }
}
```

The extension sets two container parameters:

| Parameter | Shape |
|---|---|
| `doctrine_shard.shard` | `{hash: {...}, range: {...}, uuid: {...}}` — strategy sub-configs |
| `doctrine_shard.sharding_configs` | `{FQCN: {strategy, key, shardCount, ranges}}` — entity -> config map |

These parameters are read by `services.yaml` to wire the strategy services and the resolver.

## Configuration Tree

`Configuration::getConfigTreeBuilder()` defines the YAML schema (`doctrine_shard.*`). Top-level
nodes:

| Node | Type | Required | Default | Description |
|---|---|---|---|---|
| `cache_ttl` | int | no | `86400` | TTL for shard-mapping cache entries. |
| `shard.uuid.total_shards` | int | no | `1` | Number of UUIDv7 shards. |
| `shard.uuid.shard_index_offset` | int | no | `0` | Index offset for UUID shards. |
| `shard.uuid.shard_prefix` | string | no | `shard_` | Prefix for UUID shard ids. |
| `shard.uuid.shard_bits` | int | no | `4` | Bits used to encode the shard in UUIDv7 low byte. |
| `shard.hash.total_shards` | int | no | `1` | Number of hash shards. |
| `shard.hash.shard_index_offset` | int | no | `0` | Index offset for hash shards. |
| `shard.hash.shard_prefix` | string | no | `shard_` | Prefix for hash shard ids. |
| `shard.range.shard_prefix` | string | no | `shard_` | Prefix for range shard ids. |
| `shard.range.shard_index_offset` | int | no | `0` | Index offset for range shards. |
| `shard.range.range_table` | array | yes (range strategy) | — | `[{min, max, shard}]` entries. |
| `sharding_configs` | keyed array | no | `[]` | `FQCN -> {strategy, key, shardCount, ranges}` |

## Invariants

- `I-EXT1` — Extension alias is `doctrine_shard`. The Symfony config root MUST be `doctrine_shard:`.
- `I-EXT2` — `Configuration::sharding_configs.<FQCN>.key` is `variable` (string or array) and is required when present.
- `I-EXT3` — `range_table` entries MUST have all three of `min`, `max`, `shard`.

## Source

- `src/ElriseDoctrineShardBundle.php`
- `src/DependencyInjection/DoctrineShardExtension.php`
- `src/DependencyInjection/Configuration.php`
- `src/Resources/config/services.yaml`
