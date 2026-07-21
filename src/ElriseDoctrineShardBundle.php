<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager;

use Elrise\Bundle\DoctrineShardManager\DependencyInjection\DoctrineShardExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class ElriseDoctrineShardBundle extends Bundle
{
    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
    }

    #[\Override]
    public function getContainerExtension(): ?ExtensionInterface
    {
        return new DoctrineShardExtension();
    }
}
