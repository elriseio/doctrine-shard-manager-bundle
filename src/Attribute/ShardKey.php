<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class ShardKey
{
    public function __construct(
        public string|array $fields,
    ) {
    }
}
