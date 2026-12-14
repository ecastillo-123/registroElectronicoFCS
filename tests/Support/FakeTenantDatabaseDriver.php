<?php

namespace Tests\Support;

use App\Tenancy\TenantDatabaseDriver;
use App\Tenancy\TenantManager;

/**
 * SQLite-backed fake tenant database driver for tests.
 *
 * It honours the same naming contract as the production MySQL driver while
 * pointing each database at a temporary SQLite file so migrations can run
 * against it without a MySQL server.
 */
class FakeTenantDatabaseDriver implements TenantDatabaseDriver
{
    /** @var list<string> */
    public array $created = [];

    /** @var list<string> */
    public array $dropped = [];

    public ?string $failNextCreateWith = null;

    public ?string $failNextDropWith = null;

    public function create(string $database): void
    {
        if ($this->failNextCreateWith !== null) {
            $message = $this->failNextCreateWith;
            $this->failNextCreateWith = null;

            throw new \RuntimeException($message);
        }

        $path = app(TenantManager::class)->tenantDatabasePath($database);
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        if (! is_file($path)) {
            touch($path);
        }

        $this->created[] = $database;
    }

    public function drop(string $database): void
    {
        if ($this->failNextDropWith !== null) {
            $message = $this->failNextDropWith;
            $this->failNextDropWith = null;

            throw new \RuntimeException($message);
        }

        $path = app(TenantManager::class)->tenantDatabasePath($database);

        if (is_file($path)) {
            @unlink($path);
        }

        $this->dropped[] = $database;
    }

    public function exists(string $database): bool
    {
        return is_file(app(TenantManager::class)->tenantDatabasePath($database));
    }
}
