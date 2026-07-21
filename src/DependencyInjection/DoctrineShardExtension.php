<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection;

use Elrise\Bundle\DoctrineShardManager\Context\ShardContext;
use Elrise\Bundle\DoctrineShardManager\Finder\ShardedFinder;
use Elrise\Bundle\DoctrineShardManager\Manager\ShardConnectionManager;
use Elrise\Bundle\DoctrineShardManager\Resolver\CachedShardResolver;
use Elrise\Bundle\DoctrineShardManager\Resolver\ShardResolver;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;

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
        $container->setParameter('doctrine_shard.finder.replica_aware', $config['finder']['replica_aware'] ?? false);

        $this->applyResolverCacheWiring($container, $config['resolver']['cache'] ?? []);
        $this->applyObservabilityWiring($container, $config['observability'] ?? []);
        $this->applyFinderWiring($container, $config['finder'] ?? []);
    }

    private function applyResolverCacheWiring(ContainerBuilder $container, array $cacheConfig): void
    {
        if (($cacheConfig['enabled'] ?? false) !== true) {
            return;
        }

        $definition = new \Symfony\Component\DependencyInjection\Definition(
            CachedShardResolver::class,
        );
        $definition->setDecoratedService(
            \Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface::class,
        );

        $poolServiceId = $cacheConfig['pool_service_id'] ?? null;
        if (null !== $poolServiceId) {
            $definition->setArgument('$cache', new Reference($poolServiceId));
        }

        $container->setDefinition(
            CachedShardResolver::class,
            $definition,
        );
    }

    private function applyObservabilityWiring(ContainerBuilder $container, array $observabilityConfig): void
    {
        $loggerRef = $observabilityConfig['logger'] ?? null;
        $dispatcherRef = $observabilityConfig['event_dispatcher'] ?? null;

        $loggerArgument = null !== $loggerRef ? new Reference($loggerRef) : null;
        $dispatcherArgument = null !== $dispatcherRef ? new Reference($dispatcherRef) : null;

        if ($container->hasDefinition(ShardResolver::class)) {
            $definition = $container->getDefinition(ShardResolver::class);
            $definition->setArgument('$logger', $loggerArgument);
            $definition->setArgument('$eventDispatcher', $dispatcherArgument);
        }

        if ($container->hasDefinition(CachedShardResolver::class)) {
            $definition = $container->getDefinition(CachedShardResolver::class);
            $definition->setArgument('$logger', $loggerArgument);
            $definition->setArgument('$eventDispatcher', $dispatcherArgument);
        }

        if ($container->hasDefinition(ShardConnectionManager::class)) {
            $definition = $container->getDefinition(ShardConnectionManager::class);
            $definition->setArgument('$logger', $loggerArgument);
            $definition->setArgument('$eventDispatcher', $dispatcherArgument);
        }

        if ($container->hasDefinition(ShardContext::class)) {
            $definition = $container->getDefinition(ShardContext::class);
            $definition->setArgument('$logger', $loggerArgument);
            $definition->setArgument('$eventDispatcher', $dispatcherArgument);
        }

        if ($container->hasDefinition(ShardedFinder::class)) {
            $definition = $container->getDefinition(ShardedFinder::class);
            $definition->setArgument('$eventDispatcher', $dispatcherArgument);
        }
    }

    private function applyFinderWiring(ContainerBuilder $container, array $finderConfig): void
    {
        $replicaAware = (bool) ($finderConfig['replica_aware'] ?? false);

        if ($container->hasDefinition(ShardedFinder::class)) {
            $definition = $container->getDefinition(ShardedFinder::class);
            $definition->setArgument('$defaultReplicaAware', $replicaAware);
        }
    }

    #[\Override]
    public function getAlias(): string
    {
        return 'doctrine_shard';
    }
}
