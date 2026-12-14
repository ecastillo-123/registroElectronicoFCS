<?php

namespace App\Tenancy;

use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TenantProvisioner
{
    public function __construct(
        private readonly TenantDatabaseDriver $driver,
        private readonly TenantMigrator $migrator,
    ) {}

    /**
     * Validate catalog data, create the central catalog entry and provision it.
     *
     * @param  array<string, mixed>  $data
     * @return array{company: Company, admin: User, username: string, password: ?string, created: bool}
     */
    public function provisionNew(array $data): array
    {
        $slug = (string) ($data['slug'] ?? Str::slug((string) ($data['nombre'] ?? '')));
        $dbName = (string) ($data['db_name'] ?? $this->databaseNameFor($slug));

        if ($slug === '' || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
            throw ValidationException::withMessages([
                'slug' => ['El slug solo puede contener minúsculas, números y guiones.'],
            ]);
        }

        MysqlTenantDatabaseDriver::assertValidIdentifier($dbName);

        $this->assertUniqueCatalog($slug, $dbName);

        if ($this->driver->exists($dbName)) {
            throw ValidationException::withMessages([
                'db_name' => ["La base de datos «{$dbName}» ya existe."],
            ]);
        }

        $company = Company::create([
            'nombre' => (string) $data['nombre'],
            'direccion' => $data['direccion'] ?? null,
            'slug' => $slug,
            'db_name' => $dbName,
            'status' => 'provisioning',
        ]);

        return $this->provision($company, $data);
    }

    /**
     * Provision (or idempotently resume) a company's tenant database and
     * bootstrap admin.
     *
     * @param  array<string, mixed>  $data
     * @return array{company: Company, admin: User, username: string, password: ?string, created: bool}
     */
    public function provision(Company $company, array $data = []): array
    {
        MysqlTenantDatabaseDriver::assertValidIdentifier((string) $company->db_name);
        $this->assertUniqueCatalog((string) $company->slug, (string) $company->db_name, (int) $company->getKey());

        if ($company->status === 'active') {
            $admin = $this->bootstrapAdmin($company);

            if ($admin !== null) {
                return [
                    'company' => $company,
                    'admin' => $admin,
                    'username' => $admin->username,
                    'password' => null,
                    'created' => false,
                ];
            }
        }

        $company->status = 'provisioning';
        $company->save();

        $createdDatabase = false;
        $createdAdmin = null;

        try {
            if (! $this->driver->exists($company->db_name)) {
                $this->driver->create($company->db_name);
                $createdDatabase = true;
            }

            $this->migrator->migrate($company);

            [$admin, $password, $created] = $this->ensureBootstrapAdmin($company, $data);

            if ($created) {
                $createdAdmin = $admin;
            }

            $company->status = 'active';
            $company->save();

            return [
                'company' => $company->fresh(),
                'admin' => $admin,
                'username' => (string) $admin->username,
                'password' => $password,
                'created' => $created,
            ];
        } catch (\Throwable $exception) {
            if ($createdDatabase || $this->driver->exists($company->db_name)) {
                try {
                    $this->driver->drop($company->db_name);
                } catch (\Throwable) {
                    // Best-effort compensation.
                }
            }

            if ($createdAdmin !== null) {
                $this->deleteBootstrapAdmin($createdAdmin);
            }

            try {
                $company->status = 'failed';
                $company->save();
            } catch (\Throwable) {
                // Best-effort status update.
            }

            throw $exception;
        }
    }

    private function databaseNameFor(string $slug): string
    {
        return (string) config('tenancy.db_prefix', 'checador_').str_replace('-', '_', $slug);
    }

    private function assertUniqueCatalog(string $slug, string $dbName, ?int $ignoreCompanyId = null): void
    {
        $slugQuery = Company::query()->where('slug', $slug);
        $dbQuery = Company::query()->where('db_name', $dbName);

        if ($ignoreCompanyId !== null) {
            $slugQuery->whereKeyNot($ignoreCompanyId);
            $dbQuery->whereKeyNot($ignoreCompanyId);
        }

        if ($slugQuery->exists()) {
            throw ValidationException::withMessages([
                'slug' => ["El slug «{$slug}» ya está en uso."],
            ]);
        }

        if ($dbQuery->exists()) {
            throw ValidationException::withMessages([
                'db_name' => ["El nombre de base de datos «{$dbName}» ya está en uso."],
            ]);
        }
    }

    private function bootstrapAdmin(Company $company): ?User
    {
        $membership = Membership::query()
            ->where('company_id', $company->getKey())
            ->where('role', 'admin')
            ->where('active', true)
            ->first();

        return $membership?->user;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: User, 1: ?string, 2: bool}
     */
    private function ensureBootstrapAdmin(Company $company, array $data): array
    {
        $existing = $this->bootstrapAdmin($company);

        if ($existing !== null) {
            return [$existing, null, false];
        }

        return DB::connection((string) config('tenancy.central_connection', 'central'))->transaction(function () use ($company, $data): array {
            RoleBootstrapper::ensure();

            $username = $this->uniqueBootstrapUsername($company);
            $email = $this->uniqueBootstrapEmail($company, $data['admin_email'] ?? null);
            $password = Str::password((int) config('tenancy.provisioning.password_length', 8));

            $admin = User::create([
                'name' => $data['admin_name'] ?? 'Administrador '.$company->nombre,
                'username' => $username,
                'email' => $email,
                'password' => $password,
                'is_active' => true,
                'must_change_password' => true,
            ]);
            $admin->assignRole('admin');

            Membership::create([
                'user_id' => $admin->getKey(),
                'company_id' => $company->getKey(),
                'role' => 'admin',
                'active' => true,
            ]);

            return [$admin, $password, true];
        });
    }

    private function uniqueBootstrapUsername(Company $company): string
    {
        $base = (string) config('tenancy.provisioning.bootstrap_username', 'admin');

        if (! User::query()->where('username', $base)->exists()) {
            return $base;
        }

        $candidate = $company->slug.'-admin';

        if (! User::query()->where('username', $candidate)->exists()) {
            return $candidate;
        }

        $suffix = 2;

        while (User::query()->where('username', $candidate.'-'.$suffix)->exists()) {
            $suffix++;
        }

        return $candidate.'-'.$suffix;
    }

    private function uniqueBootstrapEmail(Company $company, ?string $preferred): string
    {
        $base = $preferred !== null && $preferred !== ''
            ? $preferred
            : $company->slug.'@admin.checador.local';

        if (! User::query()->where('email', $base)->exists()) {
            return $base;
        }

        $atPosition = strpos($base, '@');
        $local = $atPosition === false ? $base : substr($base, 0, $atPosition);
        $domain = $atPosition === false ? 'admin.checador.local' : substr($base, $atPosition + 1);

        $suffix = 2;

        while (User::query()->where('email', $local.'-'.$suffix.'@'.$domain)->exists()) {
            $suffix++;
        }

        return $local.'-'.$suffix.'@'.$domain;
    }

    private function deleteBootstrapAdmin(User $admin): void
    {
        $admin->roles()->detach();
        $admin->tokens()->delete();
        Membership::query()->where('user_id', $admin->getKey())->delete();
        $admin->delete();
    }
}
