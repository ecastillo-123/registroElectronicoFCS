<?php

namespace Database\Seeders;

use App\Tenancy\RoleBootstrapper;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Central roles and permissions only. The single super_admin is created
        // via `php artisan tenancy:create-super-admin` (env-driven), never seeded.
        RoleBootstrapper::ensure();
    }
}
