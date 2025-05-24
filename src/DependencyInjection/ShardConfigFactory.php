<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection;

use Elrise\Bundle\DoctrineShardManager\DependencyInjection\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\DependencyInjection\Dto\RangeShardConfig;
use Elrise\Bundle\DoctrineShardManager\DependencyInjection\Dto\UuidShardConfig;

final readonly class ShardConfigFactory
{
    public function __construct(private array $config)
    {
    }

    public function createHashConfig(): HashShardConfig
    {
        return new HashShardConfig(...ShardConfigConverter::normalizeKeys($this->config['hash']));
    }

    public function createRangeConfig(): RangeShardConfig
    {
        return new RangeShardConfig(...ShardConfigConverter::normalizeKeys($this->config['range']));
    }

    public function createUuidConfig(): UuidShardConfig
    {
        return new UuidShardConfig(...ShardConfigConverter::normalizeKeys($this->config['uuid']));
    }
}
