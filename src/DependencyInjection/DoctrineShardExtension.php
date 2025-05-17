<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

class DoctrineShardExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        // Настройка параметров
        $container->setParameter('shard.shard_ranges', $config['shard_ranges']);
        $container->setParameter('shard.sharding_configs', $config['sharding_configs']);
        $container->setParameter('shard.connections', $config['connections']);
        $container->setParameter('shard.entity_managers', $config['entity_managers']);

        // Загрузка service.yaml
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');
    }
}
