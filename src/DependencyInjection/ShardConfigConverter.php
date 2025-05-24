<?php

declare(strict_types=1);

namespace Elrise\Bundle\DoctrineShardManager\DependencyInjection;

final class ShardConfigConverter
{
    public static function normalizeKeys(array $config): array
    {
        $converted = [];

        foreach ($config as $key => $value) {
            $converted[self::snakeToCamel($key)] = is_array($value)
                ? self::normalizeKeys($value)
                : $value;
        }

        return $converted;
    }

    private static function snakeToCamel(string $key): string
    {
        return preg_replace_callback('/_([a-z])/', static fn ($match) => strtoupper($match[1]), $key);
    }
}
