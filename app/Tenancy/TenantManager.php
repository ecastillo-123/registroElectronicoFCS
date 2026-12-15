<?php

namespace App\Tenancy;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

class TenantManager
{
    private ?TenantContext $context = null;

    private ?Company $company = null;

    private ?string $initialTenantDatabase;

    public function __construct()
    {
        $tenantConnection = config('tenancy.tenant_connection', 'tenant');
        $this->initialTenantDatabase = config("database.connections.{$tenantConnection}.database");
    }

    public function connect(Company $company, ?int $userId = null, ?string $role = null): void
    {
        $this->company = $company;
        $this->context = new TenantContext(
            companyId: (int) $company->getKey(),
            userId: $userId,
            role: $role,
            dbName: $company->db_name,
        );

        if (! config('tenancy.enabled', true)) {
            return;
        }

        $connection = $this->tenantConnection();
        $driver = config("database.connections.{$connection}.driver");

        if ($driver === 'sqlite') {
            config(["database.connections.{$connection}.database" => $this->tenantDatabasePath($company->db_name)]);
        } else {
            config(["database.connections.{$connection}.database" => $company->db_name]);
        }

        DB::purge($connection);
        DB::setDefaultConnection($connection);
    }

    /**
     * Configure the tenant connection for read-only central access without
     * changing the default connection used by central sessions and cache.
     */
    public function connectReadOnly(Company $company): void
    {
        $this->company = $company;
        $this->context = new TenantContext(
            companyId: (int) $company->getKey(),
            role: 'super_admin',
            dbName: $company->db_name,
        );

        if (! config('tenancy.enabled', true)) {
            return;
        }

        $connection = $this->tenantConnection();
        $driver = config("database.connections.{$connection}.driver");

        if ($driver === 'sqlite') {
            config(["database.connections.{$connection}.database" => $this->tenantDatabasePath($company->db_name)]);
        } else {
            config(["database.connections.{$connection}.database" => $company->db_name]);
        }

        DB::purge($connection);
    }

    /**
     * Switch the tenant connection to a raw database name. Used by legacy
     * migration where no central Company record exists yet.
     */
    public function connectDatabase(string $dbName, ?int $userId = null, ?string $role = null): void
    {
        $this->company = null;
        $this->context = new TenantContext(
            companyId: 0,
            userId: $userId,
            role: $role,
            dbName: $dbName,
        );

        $connection = $this->tenantConnection();
        $driver = config("database.connections.{$connection}.driver");

        if ($driver === 'sqlite') {
            config(["database.connections.{$connection}.database" => $this->tenantDatabasePath($dbName)]);
        } else {
            config(["database.connections.{$connection}.database" => $dbName]);
        }

        DB::purge($connection);
        DB::setDefaultConnection($connection);
    }

    public function runForDatabase(string $dbName, callable $callback): mixed
    {
        $previousCompany = $this->company;
        $previousContext = $this->context;

        $this->connectDatabase($dbName);

        try {
            return $callback($dbName);
        } finally {
            if ($previousCompany !== null) {
                $this->connect($previousCompany, $previousContext?->userId, $previousContext?->role);
            } elseif ($previousContext !== null && $previousContext->dbName !== null) {
                $this->connectDatabase($previousContext->dbName, $previousContext->userId, $previousContext->role);
            } else {
                $this->reset();
            }
        }
    }

    public function reset(): void
    {
        $this->company = null;
        $this->context = null;

        if (! config('tenancy.enabled', true)) {
            return;
        }

        $connection = $this->tenantConnection();

        if ($this->initialTenantDatabase !== null) {
            config(["database.connections.{$connection}.database" => $this->initialTenantDatabase]);
        }

        DB::purge($connection);
        DB::setDefaultConnection($this->defaultConnection());
    }

    /**
     * Execute a callback inside an explicit tenant connection and always
     * restore the previous context afterwards.
     */
    public function runFor(Company $company, callable $callback, ?int $userId = null, ?string $role = null): mixed
    {
        $previousCompany = $this->company;
        $previousContext = $this->context;

        $this->connect($company, $userId, $role);

        try {
            return $callback($company);
        } finally {
            if ($previousCompany !== null) {
                $this->connect($previousCompany, $previousContext?->userId, $previousContext?->role);
            } else {
                $this->reset();
            }
        }
    }

    public function connectedCompany(): ?Company
    {
        return $this->company;
    }

    public function context(): ?TenantContext
    {
        return $this->context;
    }

    public function companyId(): ?int
    {
        return $this->context?->companyId;
    }

    public function tenantConnection(): string
    {
        return (string) config('tenancy.tenant_connection', 'tenant');
    }

    public function defaultConnection(): string
    {
        return (string) config('tenancy.default_connection', 'central');
    }

    public function tenantDatabasePath(string $dbName): string
    {
        $connection = $this->tenantConnection();
        $driver = config("database.connections.{$connection}.driver");

        if ($driver !== 'sqlite') {
            return $dbName;
        }

        $directory = (string) (config('tenancy.sqlite_directory') ?: database_path('tenancy'));
        $directory = rtrim($directory, '/\\');

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        return $directory.DIRECTORY_SEPARATOR.$dbName.'.sqlite';
    }
}
