<?php

declare(strict_types=1);

/*
 * Wave IT — single helper for DBAL 4.2 DSN parsing.
 *
 * Doctrine DBAL 4.2 no longer expands the `url` connection parameter,
 * so every standalone script must parse the DSN through DsnParser
 * with an explicit scheme-to-driver mapping. The mapping below is the
 * project-canonical one (mirrors tests/Db/RequiresDatabase.php:35-42).
 *
 * Returned array is suitable for DriverManager::getConnection().
 */

namespace Elrise\Bundle\DoctrineShardManager\Itests\Runner;

use Doctrine\DBAL\Tools\DsnParser;

if (!function_exists('Elrise\\Bundle\\DoctrineShardManager\\Itests\\Runner\\parse_itest_dsn')) {
    function parse_itest_dsn(string $dsn): array
    {
        return (new DsnParser([
            'mysql' => 'pdo_mysql',
            'mariadb' => 'pdo_mysql',
            'postgres' => 'pdo_pgsql',
            'postgresql' => 'pdo_pgsql',
            'pgsql' => 'pdo_pgsql',
        ]))->parse($dsn);
    }
}