<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('doctrine_shard');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()

                ->integerNode('cache_ttl')
                    ->defaultValue(86400)
                    ->info('Время жизни кэша (в секундах)')
                ->end()

                ->arrayNode('shard')
                    ->addDefaultsIfNotSet()
                    ->children()

                        ->arrayNode('uuid')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->integerNode('total_shards')->defaultValue(1)->end()
                                ->integerNode('shard_index_offset')->defaultValue(0)->end()
                                ->scalarNode('shard_prefix')->defaultValue('shard_')->end()
                                ->integerNode('shard_bits')->defaultValue(4)->end()
                            ->end()
                        ->end()

                        ->arrayNode('hash')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->integerNode('total_shards')->defaultValue(1)->end()
                                ->integerNode('shard_index_offset')->defaultValue(0)->end()
                                ->scalarNode('shard_prefix')->defaultValue('shard_')->end()
                            ->end()
                        ->end()

                        ->arrayNode('range')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('shard_prefix')->defaultValue('shard_')->end()
                                ->integerNode('shard_index_offset')->defaultValue(0)->end()
                                ->arrayNode('range_table')
                                    ->arrayPrototype()
                                        ->children()
                                            ->integerNode('min')->isRequired()->end()
                                            ->integerNode('max')->isRequired()->end()
                                            ->scalarNode('shard')->isRequired()->end()
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()

                ->arrayNode('sharding_configs')
                    ->useAttributeAsKey('class')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('strategy')->defaultValue('hash')->end()
                            ->variableNode('key')->isRequired()->end()
                            ->integerNode('shardCount')->defaultValue(1)->end()
                            ->arrayNode('ranges')
                                ->arrayPrototype()
                                ->children()
                                    ->integerNode('min')->isRequired()->end()
                                    ->integerNode('max')->isRequired()->end()
                                    ->scalarNode('shard')->isRequired()->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()

                ->arrayNode('resolver')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('cache')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')->defaultFalse()->end()
                                ->scalarNode('pool_service_id')->defaultNull()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()

                ->arrayNode('finder')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('replica_aware')->defaultFalse()->end()
                    ->end()
                ->end()

                ->arrayNode('observability')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('logger')->defaultNull()->end()
                        ->scalarNode('event_dispatcher')->defaultNull()->end()
                    ->end()
                ->end()

            ->end();

        return $treeBuilder;
    }
}
