<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Exception;

use LogicException;
use Throwable;

class InvalidStrategyException extends LogicException
{
    public function __construct(string $message = 'Invalid sharding strategy', int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
