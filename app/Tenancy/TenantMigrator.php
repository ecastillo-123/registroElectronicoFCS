<?php

namespace App\Tenancy;

use App\Models\Company;
use Illuminate\Support\Facades\Artisan;

class TenantMigrator
{
    public function __construct(private readonly TenantManager $manager) {}

    public function migrate(Company $company): void
    {
        $this->manager->runFor($company, function (): void {
            $this->runTenantMigrations();
        });
    }

    public function runTenantMigrations(): void
    {
        $exitCode = Artisan::call('migrate', [
            '--database' => $this->manager->tenantConnection(),
            '--path' => config('tenancy.migrations.tenant'),
            '--realpath' => true,
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            throw new \RuntimeException('Tenant migrations failed: '.Artisan::output());
        }
    }
}
