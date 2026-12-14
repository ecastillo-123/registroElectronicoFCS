<?php

namespace App\Tenancy;

interface BackupDriver
{
    /**
     * Dump the given database into $targetPath and return the SHA-256 checksum
     * of the written backup file.
     */
    public function backup(string $database, string $targetPath): string;

    /**
     * Restore the given backup file into the target database.
     */
    public function restore(string $database, string $backupPath): void;
}
