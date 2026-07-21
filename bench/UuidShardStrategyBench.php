<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Bench;

use Elrise\Bundle\DoctrineShardManager\Config\Dto\UuidShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\UuidShardStrategy;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;

#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Revs(1)]
#[Iterations(3)]
final class UuidShardStrategyBench
{
    private UuidShardStrategy $strategy;

    /** @var list<string> */
    private array $uuids = [];

    public function setUp(): void
    {
        $this->strategy = new UuidShardStrategy(new UuidShardConfig(totalShards: 16));

        for ($index = 0; $index < 100000; ++$index) {
            $this->uuids[] = $this->strategy->generateUuidWithShard($index % 16);
        }
    }

    public function tearDown(): void
    {
        $this->uuids = [];
    }

    public function benchResolve(): void
    {
        foreach ($this->uuids as $uuid) {
            $this->strategy->resolveShardId($uuid);
        }
    }

    public function benchGenerateUuid(): void
    {
        foreach ($this->uuids as $index => $uuid) {
            $this->strategy->generateUuidWithShard($index % 16);
        }
    }
}
