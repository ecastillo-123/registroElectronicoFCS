<?php

namespace App\Tenancy;

use Symfony\Component\Process\Process;

class MysqldumpBackupDriver implements BackupDriver
{
    public function backup(string $database, string $targetPath): string
    {
        MysqlTenantDatabaseDriver::assertValidIdentifier($database);

        $directory = dirname($targetPath);

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $process = new Process($this->backupCommand($database));
        $process->setTimeout((int) config('tenancy.backup.timeout', 600));

        $handle = fopen($targetPath, 'wb');

        if ($handle === false) {
            throw new \RuntimeException("Unable to open backup target [{$targetPath}].");
        }

        try {
            $process->run(function (string $type, string $buffer) use ($handle): void {
                if ($type === Process::OUT) {
                    fwrite($handle, $buffer);
                }
            });
        } finally {
            fclose($handle);
        }

        if (! $process->isSuccessful()) {
            @unlink($targetPath);

            throw new \RuntimeException('mysqldump failed: '.$process->getErrorOutput());
        }

        return hash_file('sha256', $targetPath);
    }

    public function restore(string $database, string $backupPath): void
    {
        MysqlTenantDatabaseDriver::assertValidIdentifier($database);

        if (! is_file($backupPath)) {
            throw new \RuntimeException("Backup file [{$backupPath}] does not exist.");
        }

        $input = fopen($backupPath, 'rb');

        if ($input === false) {
            throw new \RuntimeException("Unable to open backup file [{$backupPath}].");
        }

        try {
            $process = new Process($this->restoreCommand($database));
            $process->setTimeout((int) config('tenancy.backup.timeout', 600));
            $process->setInput($input);
            $process->run();
        } finally {
            fclose($input);
        }

        if (! $process->isSuccessful()) {
            throw new \RuntimeException('mysql restore failed: '.$process->getErrorOutput());
        }
    }

    /**
     * @return list<string>
     */
    private function backupCommand(string $database): array
    {
        $config = $this->mysqlConfig();

        return [
            (string) config('tenancy.backup.mysqldump', 'mysqldump'),
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? '3306'),
            '--user='.($config['username'] ?? 'root'),
            '--password='.($config['password'] ?? ''),
            '--single-transaction',
            '--routines',
            '--triggers',
            $database,
        ];
    }

    /**
     * @return list<string>
     */
    private function restoreCommand(string $database): array
    {
        $config = $this->mysqlConfig();

        return [
            (string) config('tenancy.backup.mysql', 'mysql'),
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? '3306'),
            '--user='.($config['username'] ?? 'root'),
            '--password='.($config['password'] ?? ''),
            $database,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mysqlConfig(): array
    {
        $connection = (string) config('tenancy.central_connection', 'central');

        return (array) config("database.connections.{$connection}", []);
    }
}
