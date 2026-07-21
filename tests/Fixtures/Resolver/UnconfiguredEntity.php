<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Tests\Fixtures\Resolver;

final class UnconfiguredEntity
{
    public function __construct(private int $id)
    {
    }

    public function getId(): int
    {
        return $this->id;
    }
}
