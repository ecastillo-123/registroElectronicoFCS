<?php

namespace App\Tenancy;

use App\Models\Company;
use App\Models\Membership;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LegacyMigrationService
{
    /** @var list<string> */
    public const REQUIRED_TABLES = ['users', 'employees', 'work_centers', 'check_ins', 'roles', 'permissions'];

    /** @var list<string> */
    private const COUNTED_TABLES = [
        'users',
        'companies',
        'roles',
        'permissions',
        'work_centers',
        'employees',
        'devices',
        'check_ins',
        'shifts',
        'calendar_days',
        'rule_sets',
        'incidents',
        'correction_requests',
        'attendance_correction_effects',
        'correction_actions',
        'evidences',
        'signature_receipts',
        'audit_events',
        'workday_calculations',
        'alerts',
        'import_batches',
        'leave_requests',
    ];

    public function __construct(
        private readonly BackupDriver $backup,
        private readonly TenantManager $tenants,
        private readonly TenantMigrator $tenantMigrator,
        private readonly CentralMigrator $centralMigrator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function migrate(bool $dryRun = false): array
    {
        $backup = $this->createVerifiedBackup();
        $company = null;
        $insertedUserIds = [];
        $newRoleIds = [];
        $newPermissionIds = [];

        try {
            $report = $this->inspectLegacy();

            if ($dryRun) {
                return [
                    'applied' => false,
                    'backup' => $backup,
                    'report' => $report,
                    'company' => null,
                ];
            }

            $this->assertIntegrity($report);

            $this->centralMigrator->migrate();

            $legacyData = $this->readLegacyData();

            $company = Company::create([
                'nombre' => (string) config('tenancy.legacy.company_name', 'Federación Centro Sur'),
                'direccion' => null,
                'slug' => (string) config('tenancy.legacy.slug', 'federacion-centro-sur'),
                'db_name' => (string) config('tenancy.legacy.db_name', 'checador'),
                'status' => 'provisioning',
            ]);

            [$newRoleIds, $newPermissionIds, $spatie] = $this->copySpatieCatalog($legacyData);

            $hasEmployees = ((int) ($report['counts']['employees'] ?? 0)) > 0;
            $insertedUserIds = $this->copyUsersAndMemberships($legacyData, $company, $spatie, $hasEmployees);

            $this->tenantMigrator->migrate($company);

            $this->applyEmployeeLinksAndDropLegacyTables($legacyData);

            $this->verifyMigration($report, $legacyData, $company);

            $company->status = 'active';
            $company->save();

            RolloutFlag::enable();

            return [
                'applied' => true,
                'backup' => $backup,
                'report' => $report,
                'company' => $company->fresh(),
                'users_migrated' => count($insertedUserIds),
            ];
        } catch (\Throwable $exception) {
            $this->rollback($backup, $company, $insertedUserIds, $newRoleIds, $newPermissionIds);

            throw $exception;
        } finally {
            $this->tenants->reset();
        }
    }

    public function restoreBackup(string $backupPath, string $checksum, ?string $database = null): void
    {
        $database ??= (string) config('tenancy.legacy.database', 'checador');

        if (! is_file($backupPath)) {
            throw new LegacyMigrationException("El archivo de backup [{$backupPath}] no existe.");
        }

        actualChecksum:
            $actual = hash_file('sha256', $backupPath);

        if ($actual !== $checksum) {
            throw new LegacyMigrationException('El checksum del backup no coincide; restauración abortada.');
        }

        $this->tenants->reset();
        DB::purge($this->tenants->tenantConnection());
        $this->backup->restore($database, $backupPath);
        DB::purge($this->tenants->tenantConnection());
    }

    /**
     * @return array{0: list<int>, 1: list<int>, 2: array<string, mixed>}
     */
    private function copySpatieCatalog(array $legacyData): array
    {
        $central = DB::connection((string) config('tenancy.central_connection', 'central'));
        $beforeRoleIds = $central->table('roles')->pluck('id')->all();
        $beforePermissionIds = $central->table('permissions')->pluck('id')->all();

        RoleBootstrapper::ensure();

        $legacyPermissionNames = [];
        foreach ($legacyData['permissions'] as $permission) {
            $name = (string) ($permission['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $guard = (string) ($permission['guard_name'] ?? 'web');
            $centralPermission = Permission::query()->where('name', $name)->where('guard_name', $guard)->first();

            if (! $centralPermission) {
                $centralPermission = Permission::create(['name' => $name, 'guard_name' => $guard]);
            }

            $legacyPermissionNames[$permission['id']] = $name;
        }

        $legacyRoleNames = [];
        foreach ($legacyData['roles'] as $role) {
            $name = (string) ($role['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $guard = (string) ($role['guard_name'] ?? 'web');
            $centralRole = Role::query()->where('name', $name)->where('guard_name', $guard)->first();

            if (! $centralRole) {
                $centralRole = Role::create(['name' => $name, 'guard_name' => $guard]);
            }

            $legacyRoleNames[$role['id']] = $name;
        }

        $rolePermissions = [];
        foreach ($legacyData['role_has_permissions'] as $pivot) {
            $roleName = $legacyRoleNames[$pivot['role_id'] ?? null] ?? null;
            $permissionName = $legacyPermissionNames[$pivot['permission_id'] ?? null] ?? null;

            if ($roleName === null || $permissionName === null) {
                continue;
            }

            $rolePermissions[$roleName][$permissionName] = true;
        }

        foreach ($rolePermissions as $roleName => $permissionSet) {
            $centralRole = Role::query()->where('name', $roleName)->first();

            if ($centralRole) {
                try {
                    $centralRole->givePermissionTo(array_keys($permissionSet));
                } catch (\Throwable) {
                    // Best-effort permission preservation.
                }
            }
        }

        $newRoleIds = array_values(array_diff($central->table('roles')->pluck('id')->all(), $beforeRoleIds));
        $newPermissionIds = array_values(array_diff($central->table('permissions')->pluck('id')->all(), $beforePermissionIds));

        return [
            $newRoleIds,
            $newPermissionIds,
            [
                'legacy_role_names' => $legacyRoleNames,
                'model_has_roles' => $legacyData['model_has_roles'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $spatie
     * @return list<int>
     */
    private function copyUsersAndMemberships(array $legacyData, Company $company, array $spatie, bool $hasEmployees = false): array
    {
        $central = DB::connection((string) config('tenancy.central_connection', 'central'));
        $legacyRoleNames = $spatie['legacy_role_names'] ?? [];
        $modelHasRoles = $spatie['model_has_roles'] ?? [];

        $rolesByUser = [];
        foreach ($modelHasRoles as $pivot) {
            $modelId = (int) ($pivot['model_id'] ?? 0);
            $roleName = $legacyRoleNames[$pivot['role_id'] ?? null] ?? null;

            if ($modelId === 0 || $roleName === null) {
                continue;
            }

            $rolesByUser[$modelId][$roleName] = true;
        }

        $inserted = [];
        $now = now();

        foreach ($legacyData['users'] as $row) {
            $id = (int) $row['id'];

            $central->table('users')->insert([
                'id' => $id,
                'username' => null,
                'name' => (string) ($row['name'] ?? 'Usuario'),
                'email' => (string) ($row['email'] ?? ''),
                'email_verified_at' => $row['email_verified_at'] ?? null,
                'password' => (string) ($row['password'] ?? ''),
                'is_active' => (bool) ($row['is_active'] ?? true),
                'must_change_password' => false,
                'remember_token' => $row['remember_token'] ?? null,
                'created_at' => $row['created_at'] ?? $now,
                'updated_at' => $row['updated_at'] ?? $now,
            ]);

            $inserted[] = $id;

            $roleNames = array_keys($rolesByUser[$id] ?? []);
            $membershipRole = $this->pickMembershipRole($roleNames);

            if ($roleNames === []) {
                $roleNames = [$membershipRole];
            }

            $user = User::query()->find($id);

            if ($user) {
                try {
                    $user->assignRole($roleNames);
                } catch (\Throwable) {
                    $user->assignRole($membershipRole);
                }
            }

            $employeeId = $row['employee_id'] ?? null;

            Membership::create([
                'user_id' => $id,
                'company_id' => $company->getKey(),
                'role' => $membershipRole,
                'active' => (bool) ($row['is_active'] ?? true),
                'bootstrap_exception' => ! $hasEmployees
                    && ($employeeId === null || $employeeId === '')
                    && $membershipRole === 'admin',
            ]);
        }

        return $inserted;
    }

    /**
     * @param  list<string>  $roleNames
     */
    private function pickMembershipRole(array $roleNames): string
    {
        foreach (['admin', 'revisor', 'consulta'] as $role) {
            if (in_array($role, $roleNames, true)) {
                return $role;
            }
        }

        return 'consulta';
    }

    private function applyEmployeeLinksAndDropLegacyTables(array $legacyData): void
    {
        $legacyDb = (string) config('tenancy.legacy.database', 'checador');

        $this->tenants->runForDatabase($legacyDb, function () use ($legacyData): void {
            foreach ($legacyData['users'] as $row) {
                if (($row['employee_id'] ?? null) !== null && $row['employee_id'] !== '') {
                    DB::connection('tenant')->table('employees')
                        ->where('id', $row['employee_id'])
                        ->update(['central_user_id' => (int) $row['id']]);
                }
            }

            $schema = Schema::connection('tenant');
            $schema->dropIfExists('users');
            $schema->dropIfExists('companies');
        });
    }

    private function verifyMigration(array $report, array $legacyData, Company $company): void
    {
        $central = DB::connection((string) config('tenancy.central_connection', 'central'));

        foreach ($legacyData['users'] as $row) {
            $centralUser = $central->table('users')->where('id', $row['id'])->first();

            if (! $centralUser
                || $centralUser->email !== $row['email']
                || $centralUser->password !== $row['password']) {
                throw new LegacyMigrationException("No se pudo verificar el usuario migrado [{$row['id']}].");
            }

            $membership = $central->table('user_company')
                ->where('user_id', $row['id'])
                ->where('company_id', $company->getKey())
                ->first();

            if (! $membership) {
                throw new LegacyMigrationException("No se pudo verificar la membresía del usuario [{$row['id']}].");
            }
        }

        $membershipCount = $central->table('user_company')->where('company_id', $company->getKey())->count();

        if ($membershipCount !== count($legacyData['users'])) {
            throw new LegacyMigrationException('La cantidad de membresías migradas no coincide con los usuarios legados.');
        }

        $legacyDb = (string) config('tenancy.legacy.database', 'checador');

        $this->tenants->runForDatabase($legacyDb, function () use ($report, $legacyData): void {
            $schema = Schema::connection('tenant');

            if ($schema->hasTable('users') || $schema->hasTable('companies')) {
                throw new LegacyMigrationException('Las tablas legadas de identidad no fueron eliminadas del tenant.');
            }

            foreach (['work_centers', 'employees', 'devices', 'check_ins', 'leave_requests'] as $table) {
                $before = (int) ($report['counts'][$table] ?? 0);
                $current = $schema->hasTable($table)
                    ? DB::connection('tenant')->table($table)->count()
                    : 0;

                if ($current !== $before) {
                    throw new LegacyMigrationException("Conteo inconsistente tras la migración en tabla [{$table}].");
                }
            }

            foreach ($legacyData['users'] as $row) {
                $employeeId = $row['employee_id'] ?? null;

                if ($employeeId === null || $employeeId === '') {
                    continue;
                }

                $employee = DB::connection('tenant')->table('employees')->where('id', $employeeId)->first();

                if (! $employee || (int) $employee->central_user_id !== (int) $row['id']) {
                    throw new LegacyMigrationException("El colaborador [{$employeeId}] no quedó vinculado al usuario [{$row['id']}].");
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectLegacy(): array
    {
        $legacyDb = (string) config('tenancy.legacy.database', 'checador');

        return $this->tenants->runForDatabase($legacyDb, function () use ($legacyDb): array {
            $schema = Schema::connection('tenant');
            $db = DB::connection('tenant');

            $missing = [];

            foreach (self::REQUIRED_TABLES as $table) {
                if (! $schema->hasTable($table)) {
                    $missing[] = $table;
                }
            }

            $counts = [];
            foreach (self::COUNTED_TABLES as $table) {
                $counts[$table] = $schema->hasTable($table) ? $db->table($table)->count() : 0;
            }

            $orphans = [
                'users_employee' => 0,
                'checkins_user' => 0,
                'checkins_employee' => 0,
                'devices_user' => 0,
            ];

            if ($schema->hasTable('users') && $schema->hasTable('employees') && $schema->hasColumn('users', 'employee_id')) {
                $orphans['users_employee'] = $db->table('users')
                    ->whereNotNull('employee_id')
                    ->whereNotIn('employee_id', function ($query): void {
                        $query->select('id')->from('employees');
                    })
                    ->count();
            }

            if ($schema->hasTable('check_ins') && $schema->hasTable('users') && $schema->hasColumn('check_ins', 'user_id')) {
                $orphans['checkins_user'] = $db->table('check_ins')
                    ->whereNotNull('user_id')
                    ->whereNotIn('user_id', function ($query): void {
                        $query->select('id')->from('users');
                    })
                    ->count();
            }

            if ($schema->hasTable('check_ins') && $schema->hasTable('employees') && $schema->hasColumn('check_ins', 'employee_id')) {
                $orphans['checkins_employee'] = $db->table('check_ins')
                    ->whereNotNull('employee_id')
                    ->whereNotIn('employee_id', function ($query): void {
                        $query->select('id')->from('employees');
                    })
                    ->count();
            }

            if ($schema->hasTable('devices') && $schema->hasTable('users') && $schema->hasColumn('devices', 'user_id')) {
                $orphans['devices_user'] = $db->table('devices')
                    ->whereNotNull('user_id')
                    ->whereNotIn('user_id', function ($query): void {
                        $query->select('id')->from('users');
                    })
                    ->count();
            }

            $duplicateEmails = 0;
            $duplicateLinks = 0;

            if ($schema->hasTable('users')) {
                $duplicateEmails = $db->table('users')
                    ->select('email')
                    ->whereNotNull('email')
                    ->groupBy('email')
                    ->havingRaw('COUNT(*) > 1')
                    ->get()
                    ->count();

                if ($schema->hasColumn('users', 'employee_id')) {
                    $duplicateLinks = $db->table('users')
                        ->select('employee_id')
                        ->whereNotNull('employee_id')
                        ->groupBy('employee_id')
                        ->havingRaw('COUNT(*) > 1')
                        ->get()
                        ->count();
                }
            }

            $centralConnection = (string) config('tenancy.central_connection', 'central');
            $central = DB::connection($centralConnection);
            $centralSchema = Schema::connection($centralConnection);

            $companyConflicts = $centralSchema->hasTable('companies')
                ? $central->table('companies')
                    ->where('slug', (string) config('tenancy.legacy.slug', 'federacion-centro-sur'))
                    ->orWhere('db_name', (string) config('tenancy.legacy.db_name', 'checador'))
                    ->count()
                : 0;

            $userConflicts = 0;
            if ($centralSchema->hasTable('users') && $schema->hasTable('users')) {
                $ids = $db->table('users')->pluck('id')->all();
                $emails = $db->table('users')->whereNotNull('email')->pluck('email')->all();

                if ($ids !== [] || $emails !== []) {
                    $userConflicts = $central->table('users')
                        ->where(function ($query) use ($ids, $emails): void {
                            if ($ids !== []) {
                                $query->whereIn('id', $ids);
                            }
                            if ($emails !== []) {
                                $query->orWhereIn('email', $emails);
                            }
                        })
                        ->count();
                }
            }

            $blocking = [];
            if ($missing !== []) {
                $blocking[] = 'Faltan tablas requeridas: '.implode(', ', $missing).'.';
            }
            if ($duplicateEmails > 0) {
                $blocking[] = "Existen {$duplicateEmails} correos duplicados en usuarios legados.";
            }
            if ($duplicateLinks > 0) {
                $blocking[] = "Existen {$duplicateLinks} colaboradores vinculados a más de un usuario legado.";
            }
            if ($orphans['users_employee'] > 0) {
                $blocking[] = "Existen {$orphans['users_employee']} usuarios con colaborador inexistente.";
            }
            if ($companyConflicts > 0 || $userConflicts > 0) {
                $blocking[] = 'Existen conflictos con registros ya presentes en la base central.';
            }

            return [
                'legacy_database' => $legacyDb,
                'counts' => $counts,
                'orphans' => $orphans,
                'checks' => [
                    'required_tables' => $missing === [],
                    'missing_tables' => $missing,
                    'duplicate_emails' => $duplicateEmails,
                    'duplicate_employee_links' => $duplicateLinks,
                    'users_employee_orphans' => $orphans['users_employee'],
                    'central_company_conflicts' => $companyConflicts,
                    'central_user_conflicts' => $userConflicts,
                ],
                'blocking' => $blocking,
            ];
        });
    }

    private function assertIntegrity(array $report): void
    {
        $blocking = $report['blocking'] ?? [];

        if ($blocking !== []) {
            throw new LegacyMigrationException('Integridad inválida antes de mutar datos: '.implode(' ', $blocking));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readLegacyData(): array
    {
        $legacyDb = (string) config('tenancy.legacy.database', 'checador');

        return $this->tenants->runForDatabase($legacyDb, function () use ($legacyDb): array {
            $schema = Schema::connection('tenant');
            $db = DB::connection('tenant');

            $rows = static function (string $table) use ($schema, $db): array {
                if (! $schema->hasTable($table)) {
                    return [];
                }

                return $db->table($table)->get()->map(fn ($row): array => (array) $row)->all();
            };

            return [
                'legacy_database' => $legacyDb,
                'users' => $rows('users'),
                'roles' => $rows('roles'),
                'permissions' => $rows('permissions'),
                'role_has_permissions' => $rows('role_has_permissions'),
                'model_has_roles' => $rows('model_has_roles'),
            ];
        });
    }

    /**
     * @return array{database: string, path: string, checksum: string, verified: bool}
     */
    private function createVerifiedBackup(): array
    {
        $database = (string) config('tenancy.legacy.database', 'checador');
        $directory = (string) config('tenancy.backup.path');

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $path = rtrim($directory, '/\\').DIRECTORY_SEPARATOR
            .'legacy-'.$database.'-'.now()->format('Ymd_His').'-'.bin2hex(random_bytes(3)).'.sql';

        $checksum = $this->backup->backup($database, $path);

        if (! is_file($path)) {
            throw new LegacyMigrationException('El backup no fue creado.');
        }

        $actual = hash_file('sha256', $path);

        if ($actual !== $checksum) {
            throw new LegacyMigrationException('La verificación de checksum del backup falló.');
        }

        return [
            'database' => $database,
            'path' => $path,
            'checksum' => $checksum,
            'verified' => true,
        ];
    }

    private function rollback(
        array $backup,
        ?Company $company,
        array $userIds,
        array $roleIds,
        array $permissionIds,
    ): void {
        try {
            $this->tenants->reset();
            DB::purge($this->tenants->tenantConnection());
            $this->restoreBackup(
                (string) $backup['path'],
                (string) $backup['checksum'],
                (string) ($backup['database'] ?? config('tenancy.legacy.database', 'checador')),
            );
        } catch (\Throwable) {
            // Best-effort restore.
        }

        try {
            $central = DB::connection((string) config('tenancy.central_connection', 'central'));

            if ($userIds !== []) {
                $central->table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', $userIds)->delete();
                $central->table('model_has_permissions')->where('model_type', User::class)->whereIn('model_id', $userIds)->delete();
                $central->table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $userIds)->delete();
                $central->table('user_company')->whereIn('user_id', $userIds)->delete();
                $central->table('users')->whereIn('id', $userIds)->delete();
            }

            if ($company !== null) {
                $central->table('user_company')->where('company_id', $company->getKey())->delete();
                $company->delete();
            }

            if ($permissionIds !== []) {
                $central->table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
                $central->table('model_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
                $central->table('permissions')->whereIn('id', $permissionIds)->delete();
            }

            if ($roleIds !== []) {
                $central->table('role_has_permissions')->whereIn('role_id', $roleIds)->delete();
                $central->table('model_has_roles')->whereIn('role_id', $roleIds)->delete();
                $central->table('roles')->whereIn('id', $roleIds)->delete();
            }
        } catch (\Throwable) {
            // Best-effort central cleanup.
        }

        try {
            RolloutFlag::disable();
        } catch (\Throwable) {
            // Best-effort flag update.
        }

        $this->tenants->reset();
    }
}
