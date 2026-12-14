<?php

namespace Tests\Support;

use App\Tenancy\BackupDriver;
use App\Tenancy\TenantManager;

/**
 * SQLite file copy backup driver for tests.
 */
class FakeBackupDriver implements BackupDriver
{
    /** @var list<string> */
    public array $backups = [];

    /** @var list<string> */
    public array $restores = [];

    public function __construct(
        private readonly ?\Closure $onBackup = null,
        private readonly ?\Closure $onRestore = null,
    ) {}

    public function backup(string $database, string $targetPath): string
    {
        $source = app(TenantManager::class)->tenantDatabasePath($database);
        $directory = dirname($targetPath);

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        copy($source, $targetPath);

        if ($this->onBackup) {
            ($this->onBackup)($database, $targetPath);
        }

        $this->backups[] = $targetPath;

        return hash_file('sha256', $targetPath);
    }

    public function restore(string $database, string $backupPath): void
    {
        $target = app(TenantManager::class)->tenantDatabasePath($database);
        copy($backupPath, $target);

        if ($this->onRestore) {
            ($this->onRestore)($database, $backupPath);
        }

        $this->restores[] = $backupPath;
    }
}
