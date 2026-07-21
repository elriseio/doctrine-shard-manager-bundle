<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Command;

use Elrise\Bundle\DoctrineShardManager\Attribute\Sharding;
use Elrise\Bundle\DoctrineShardManager\Command\ShardExplainCommand;
use Elrise\Bundle\DoctrineShardManager\Contract\ShardResolverInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[Sharding(strategy: 'hash', key: 'id', shardCount: 4)]
final class FakeShardExplainedEntity
{
    public function getId(): int
    {
        return 42;
    }
}

#[AllowMockObjectsWithoutExpectations]
final class ShardExplainCommandTest extends TestCase
{
    public function testKnownKeyAndStrategy(): void
    {
        $resolver = $this->createMock(ShardResolverInterface::class);
        $resolver->expects(self::once())
            ->method('resolveShardIdFromId')
            ->with(42, FakeShardExplainedEntity::class)
            ->willReturn('shard_2');

        $command = new ShardExplainCommand($resolver, [
            FakeShardExplainedEntity::class => ['strategy' => 'hash', 'shardCount' => 4],
        ]);
        $application = new Application();
        $application->add($command);
        $tester = new CommandTester($application->find('shard:explain'));

        $exit = $tester->execute([
            'key' => '42',
            '--entity' => FakeShardExplainedEntity::class,
        ]);

        self::assertSame(0, $exit);
        $display = $tester->getDisplay();
        self::assertStringContainsString('"shard_id": "shard_2"', $display);
        self::assertStringContainsString('"strategy": "hash"', $display);
        self::assertStringContainsString('"cache_hit_estimate": "n/a"', $display);
    }

    public function testUnknownKey(): void
    {
        $resolver = $this->createMock(ShardResolverInterface::class);

        $command = new ShardExplainCommand($resolver, []);
        $application = new Application();
        $application->add($command);
        $tester = new CommandTester($application->find('shard:explain'));

        $exit = $tester->execute([
            'key' => 'foo',
            '--entity' => 'NoSuchClass',
        ]);

        self::assertSame(1, $exit);
        self::assertStringContainsString("Unknown entity class 'NoSuchClass'", $tester->getDisplay());
    }
}
