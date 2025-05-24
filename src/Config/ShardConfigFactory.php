<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Config;

use Elrise\Bundle\DoctrineShardManager\Config\Dto\HashShardConfig;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\RangeShardConfig;
use Elrise\Bundle\DoctrineShardManager\Config\Dto\UuidShardConfig;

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
