<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class DoctrineShardExtension extends Extension
{
    #[\Override]
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('services.yaml');

        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('doctrine_shard.shard', $config['shard']);
        $container->setParameter('doctrine_shard.sharding_configs', $config['sharding_configs'] ?? []);

        $this->applyResolverCacheWiring($container, $config['resolver']['cache'] ?? []);
    }

    private function applyResolverCacheWiring(ContainerBuilder $container, array $cacheConfig): void
    {
        if (($cacheConfig['enabled'] ?? false) !== true) {
            return;
        }

        $definition = new \Symfony\Component\DependencyInjection\Definition(
            \Elrise\Bundle\DoctrineShardManager\Resolver\CachedShardResolver::class,
        );
        $definition->setDecoratedService(
            \Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface::class,
        );

        $poolServiceId = $cacheConfig['pool_service_id'] ?? null;
        if ($poolServiceId !== null) {
            $definition->setArgument('$cache', new \Symfony\Component\DependencyInjection\Reference($poolServiceId));
        }

        $container->setDefinition(
            'Elrise\Bundle\DoctrineShardManager\Resolver\CachedShardResolver',
            $definition,
        );
    }

    #[\Override]
    public function getAlias(): string
    {
        return 'doctrine_shard';
    }
}
