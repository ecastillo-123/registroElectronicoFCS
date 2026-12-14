<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\Artisan;

class CentralMigrator
{
    public function migrate(): void
    {
        $exitCode = Artisan::call('migrate', [
            '--database' => (string) config('tenancy.central_connection', 'central'),
            '--path' => config('tenancy.migrations.central'),
            '--realpath' => true,
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            throw new \RuntimeException('Central migrations failed: '.Artisan::output());
        }
    }
}
