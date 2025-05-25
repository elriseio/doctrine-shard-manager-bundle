<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Exception;

class ShardingConfigNotFoundException extends \LogicException
{
    public function __construct(string $message = 'Sharding config not found', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
