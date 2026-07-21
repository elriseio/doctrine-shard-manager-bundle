<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Bench;

use Doctrine\DBAL\Connection;
use Elrise\Bundle\DoctrineShardManager\Manager\ShardConnectionManager;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;

#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Revs(1)]
#[Iterations(3)]
final class ShardConnectionManagerBench
{
    private ShardConnectionManager $manager4;

    private ShardConnectionManager $manager16;

    private ShardConnectionManager $manager64;

    public function setUp(): void
    {
        $connection = new class extends Connection {
            public function __construct()
            {
            }
        };
        $this->manager4 = new ShardConnectionManager($this->buildConnections(4, $connection));
        $this->manager16 = new ShardConnectionManager($this->buildConnections(16, $connection));
        $this->manager64 = new ShardConnectionManager($this->buildConnections(64, $connection));
    }

    public function tearDown(): void
    {
    }

    public function benchSwitchToShard4(): void
    {
        $this->manager4->switchToShard('shard_0');
    }

    public function benchSwitchToShard16(): void
    {
        $this->manager16->switchToShard('shard_0');
    }

    public function benchSwitchToShard64(): void
    {
        $this->manager64->switchToShard('shard_0');
    }

    public function benchGetConnectionForShard4(): void
    {
        $this->manager4->getConnectionForShard('shard_0');
    }

    public function benchGetConnectionForShard16(): void
    {
        $this->manager16->getConnectionForShard('shard_0');
    }

    public function benchGetConnectionForShard64(): void
    {
        $this->manager64->getConnectionForShard('shard_0');
    }

    /** @return array<string, Connection> */
    private function buildConnections(int $count, Connection $connection): array
    {
        $connections = [];

        for ($index = 0; $index < $count; ++$index) {
            $connections['shard_' . $index] = $connection;
        }

        return $connections;
    }
}
