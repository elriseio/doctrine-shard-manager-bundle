<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Bench;

use Elrise\Bundle\DoctrineShardManager\Config\Dto\RangeShardConfig;
use Elrise\Bundle\DoctrineShardManager\Strategy\RangeShardStrategy;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;

#[BeforeMethods('setUp')]
#[AfterMethods('tearDown')]
#[Revs(1)]
#[Iterations(3)]
final class RangeShardStrategyBench
{
    private RangeShardConfig $config;

    private RangeShardStrategy $strategy;

    /** @var list<int> */
    private array $keys = [];

    public function setUp(): void
    {
        $rangeTable = [];

        for ($index = 0; $index < 12; ++$index) {
            $rangeTable[] = [
                'min' => $index * 1000,
                'max' => (($index + 1) * 1000) - 1,
                'shard' => 'shard_' . $index,
            ];
        }

        $this->config = new RangeShardConfig($rangeTable);
        $this->strategy = new RangeShardStrategy($this->config);

        for ($index = 0; $index < 100000; ++$index) {
            $this->keys[] = ($index * 37) % 12000;
        }
    }

    public function tearDown(): void
    {
        $this->keys = [];
    }

    public function benchResolveHot(): void
    {
        foreach ($this->keys as $key) {
            $this->strategy->resolveShardId($key);
        }
    }

    public function benchResolveCold(): void
    {
        foreach ($this->keys as $key) {
            (new RangeShardStrategy($this->config))->resolveShardId($key);
        }
    }
}
