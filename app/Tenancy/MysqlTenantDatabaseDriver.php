<?php

namespace App\Tenancy;

use PDO;

class MysqlTenantDatabaseDriver implements TenantDatabaseDriver
{
    public static function assertValidIdentifier(string $identifier): void
    {
        $pattern = (string) config('tenancy.identifier_pattern', '/^[a-z0-9_]+$/');

        if ($identifier === '' || preg_match($pattern, $identifier) !== 1) {
            throw new \InvalidArgumentException("Invalid tenant database identifier: [{$identifier}].");
        }
    }

    public function create(string $database): void
    {
        self::assertValidIdentifier($database);

        $this->pdo()->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    public function drop(string $database): void
    {
        self::assertValidIdentifier($database);

        $this->pdo()->exec("DROP DATABASE IF EXISTS `{$database}`");
    }

    public function exists(string $database): bool
    {
        self::assertValidIdentifier($database);

        $statement = $this->pdo()->prepare(
            'SELECT COUNT(*) FROM information_schema.schemata WHERE SCHEMA_NAME = ?'
        );
        $statement->execute([$database]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function pdo(): PDO
    {
        $connection = (string) config('tenancy.central_connection', 'central');
        $config = (array) config("database.connections.{$connection}", []);

        $dsn = sprintf(
            'mysql:host=%s;port=%s;charset=%s',
            $config['host'] ?? '127.0.0.1',
            $config['port'] ?? '3306',
            $config['charset'] ?? 'utf8mb4',
        );

        if (! empty($config['unix_socket'])) {
            $dsn = sprintf(
                'mysql:unix_socket=%s;charset=%s',
                $config['unix_socket'],
                $config['charset'] ?? 'utf8mb4',
            );
        }

        return new PDO(
            $dsn,
            (string) ($config['username'] ?? 'root'),
            (string) ($config['password'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }
}
