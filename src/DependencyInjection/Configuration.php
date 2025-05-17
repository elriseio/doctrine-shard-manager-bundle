<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('doctrine_shard');

        $rootNode = $treeBuilder->getRootNode();
        $rootNode
            ->children()
                ->arrayNode('shard_ranges')
                    ->isRequired()
                        ->requiresAtLeastOneElement()
                        ->arrayPrototype()
                        ->children()
                            ->integerNode('min')->isRequired()->end()
                            ->integerNode('max')->isRequired()->end()
                            ->scalarNode('shard')->isRequired()->end()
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
            ->end()

            ->arrayNode('connections')
                ->useAttributeAsKey('shard')
                ->scalarPrototype()->end()
            ->end()

            ->arrayNode('entity_managers')
                ->useAttributeAsKey('shard')
                ->scalarPrototype()->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
