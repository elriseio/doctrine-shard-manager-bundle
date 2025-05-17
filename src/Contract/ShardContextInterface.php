<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Contract;

use Doctrine\ORM\EntityManagerInterface;

interface ShardContextInterface
{
    /**
     * Выполнить callback в контексте нужного шарда (connection + EM).
     *
     * @param mixed $key — шард-ключ (например, userId или partitionId)
     * @param callable(EntityManagerInterface, string): mixed $callback — колбэк, которому передаётся EntityManager и shardId
     * @return mixed — что вернёт колбэк
     */
    public function withKey(mixed $key, callable $callback): mixed;
}
