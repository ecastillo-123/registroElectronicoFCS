<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\Membership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;

trait InteractsWithTenancy
{
    protected Company $defaultCompany;

    protected string $tenancyDirectory;

    protected function setUpInteractsWithTenancy(): void
    {
        $this->tenancyDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'checador-tenancy-'.bin2hex(random_bytes(6));
        mkdir($this->tenancyDirectory, 0777, true);
        mkdir($this->tenancyDirectory.DIRECTORY_SEPARATOR.'backups', 0777, true);

        config([
            'tenancy.enabled' => true,
            'tenancy.central_connection' => 'central',
            'tenancy.tenant_connection' => 'tenant',
            'tenancy.default_connection' => 'central',
            'tenancy.sqlite_directory' => $this->tenancyDirectory,
            'tenancy.backup.path' => $this->tenancyDirectory.DIRECTORY_SEPARATOR.'backups',
            'tenancy.legacy.database' => 'checador',
            'database.default' => 'central',
            'database.connections.central' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.connections.tenant' => [
                'driver' => 'sqlite',
                'database' => $this->tenancyDirectory.DIRECTORY_SEPARATOR.'tenant_default.sqlite',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('central');
        DB::purge('tenant');
        app(TenantManager::class)->reset();

        $this->artisan('migrate', [
            '--database' => 'central',
            '--path' => 'database/migrations/central',
            '--force' => true,
        ]);

        $this->defaultCompany = Company::create([
            'nombre' => 'Cooperativa Default',
            'direccion' => 'Av. Default 100',
            'slug' => 'default-coop',
            'db_name' => 'tenant_default',
            'status' => 'active',
        ]);

        $this->migrateTenant($this->defaultCompany);
        app(TenantManager::class)->connect($this->defaultCompany);

        $directory = $this->tenancyDirectory;

        $this->beforeApplicationDestroyed(function () use ($directory): void {
            try {
                DB::purge('central');
                DB::purge('tenant');
                app(TenantManager::class)->reset();
            } catch (\Throwable) {
                // Ignore teardown issues.
            }

            $this->deleteDirectory($directory);
        });
    }

    protected function migrateTenant(Company $company): void
    {
        $manager = app(TenantManager::class);
        $path = $manager->tenantDatabasePath($company->db_name);

        if (! is_file($path)) {
            touch($path);
        }

        $previous = $manager->connectedCompany();
        $previousContext = $manager->context();

        $manager->connect($company);

        try {
            $this->artisan('migrate', [
                '--database' => config('tenancy.tenant_connection', 'tenant'),
                '--path' => 'database/migrations/tenant',
                '--force' => true,
            ]);
        } finally {
            if ($previous) {
                $manager->connect($previous, $previousContext?->userId, $previousContext?->role);
            } else {
                $manager->reset();
            }
        }
    }

    protected function createTenantCompany(string $slug, ?string $nombre = null): Company
    {
        $company = Company::create([
            'nombre' => $nombre ?? ucfirst($slug),
            'direccion' => null,
            'slug' => $slug,
            'db_name' => 'tenant_'.str_replace('-', '_', $slug),
            'status' => 'active',
        ]);

        $this->migrateTenant($company);

        return $company;
    }

    protected function connectTenant(Company $company, ?User $user = null, ?string $role = null): void
    {
        app(TenantManager::class)->connect($company, $user?->getKey(), $role);
    }

    protected function createCoopUser(
        Company $company,
        string $role = 'admin',
        array $attributes = [],
        bool $assignSpatieRole = true,
    ): User {
        $user = User::create(array_merge([
            'name' => ucfirst($role).' User',
            'username' => strtolower($role).'_'.bin2hex(random_bytes(4)),
            'email' => strtolower($role).'_'.bin2hex(random_bytes(4)).'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ], $attributes));

        $this->createMembership($user, $company, $role);

        if ($assignSpatieRole) {
            $this->seedRolesAndPermissions();
            $user->assignRole($role);
        }

        return $user;
    }

    protected function createMembership(User $user, Company $company, string $role = 'admin', bool $active = true): Membership
    {
        return Membership::create([
            'user_id' => $user->getKey(),
            'company_id' => $company->getKey(),
            'role' => $role,
            'active' => $active,
        ]);
    }

    protected function seedRolesAndPermissions(): void
    {
        $permisos = [
            'ver_checadas',
            'validar_checadas',
            'gestionar_centros',
            'gestionar_empresas',
            'gestionar_empleados',
            'gestionar_usuarios',
            'gestionar_roles',
            'gestionar_jornadas',
            'gestionar_calendario',
            'gestionar_reglas',
            'gestionar_incidencias',
            'gestionar_correcciones',
            'ver_auditoria',
            'ver_reportes',
        ];

        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }

        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $revisor = Role::firstOrCreate(['name' => 'revisor', 'guard_name' => 'web']);
        $consulta = Role::firstOrCreate(['name' => 'consulta', 'guard_name' => 'web']);
        $superAdmin = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $admin->syncPermissions($permisos);
        $revisor->syncPermissions(['ver_checadas', 'validar_checadas', 'gestionar_incidencias', 'gestionar_correcciones', 'ver_reportes']);
        $consulta->syncPermissions(['ver_checadas']);
        $superAdmin->syncPermissions($permisos);
    }

    private function deleteDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = scandir($directory) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$item;

            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
