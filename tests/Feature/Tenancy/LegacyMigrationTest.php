<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\User;
use App\Tenancy\BackupDriver;
use App\Tenancy\LegacyMigrationException;
use App\Tenancy\LegacyMigrationService;
use App\Tenancy\TenantManager;
use App\Tenancy\TenantMigrator;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Support\FakeBackupDriver;
use Tests\TestCase;

class LegacyMigrationTest extends TestCase
{
    use InteractsWithTenancy;

    private FakeBackupDriver $backupDriver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupDriver = new FakeBackupDriver;
        $this->app->instance(BackupDriver::class, $this->backupDriver);
    }

    private function legacyDatabasePath(): string
    {
        $dbName = (string) config('tenancy.legacy.database', 'checador');
        $path = app(TenantManager::class)->tenantDatabasePath($dbName);

        if (! is_file($path)) {
            touch($path);
        }

        config([
            'database.connections.legacy' => [
                'driver' => 'sqlite',
                'database' => $path,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge('legacy');

        return $path;
    }

    /**
     * @param  list<string>  $skipTables
     */
    private function createLegacySchema(array $skipTables = []): void
    {
        $this->legacyDatabasePath();
        $schema = Schema::connection('legacy');

        if (! in_array('migrations', $skipTables, true)) {
            $schema->create('migrations', function (Blueprint $table): void {
                $table->string('migration');
                $table->integer('batch');
            });
        }

        if (! in_array('users', $skipTables, true)) {
            $schema->create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('employee_id')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (! in_array('companies', $skipTables, true)) {
            $schema->create('companies', function (Blueprint $table): void {
                $table->id();
                $table->string('nombre');
                $table->string('direccion')->nullable();
                $table->timestamps();
            });
        }

        if (! in_array('roles', $skipTables, true)) {
            $schema->create('permissions', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name')->default('web');
                $table->timestamps();
            });

            $schema->create('roles', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name')->default('web');
                $table->timestamps();
            });

            $schema->create('model_has_permissions', function (Blueprint $table): void {
                $table->unsignedBigInteger('permission_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->primary(['permission_id', 'model_id', 'model_type']);
            });

            $schema->create('model_has_roles', function (Blueprint $table): void {
                $table->unsignedBigInteger('role_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->primary(['role_id', 'model_id', 'model_type']);
            });

            $schema->create('role_has_permissions', function (Blueprint $table): void {
                $table->unsignedBigInteger('permission_id');
                $table->unsignedBigInteger('role_id');
                $table->primary(['permission_id', 'role_id']);
            });
        }

        if (! in_array('work_centers', $skipTables, true)) {
            $schema->create('work_centers', function (Blueprint $table) use ($skipTables): void {
                $table->id();
                $table->unsignedBigInteger('company_id')->nullable();
                $table->string('nombre');
                $table->string('direccion')->nullable();
                $table->decimal('lat', 10, 7)->default(0);
                $table->decimal('lng', 10, 7)->default(0);
                $table->unsignedInteger('radio_metros')->default(100);
                $table->boolean('activo')->default(true);
                $table->timestamps();

                if (! in_array('companies', $skipTables, true)) {
                    $table->foreign('company_id')->references('id')->on('companies')->nullOnDelete();
                }
            });
        }

        if (! in_array('employees', $skipTables, true)) {
            $schema->create('employees', function (Blueprint $table): void {
                $table->id();
                $table->string('numero_empleado')->unique();
                $table->string('nombre');
                $table->string('apellido_paterno');
                $table->string('apellido_materno')->nullable();
                $table->string('email')->nullable();
                $table->string('telefono')->nullable();
                $table->unsignedBigInteger('work_center_id')->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();
            });
        }

        if (! in_array('devices', $skipTables, true)) {
            $schema->create('devices', function (Blueprint $table) use ($skipTables): void {
                $table->id();
                $table->string('uuid')->unique();
                $table->string('modelo')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();

                if (! in_array('users', $skipTables, true)) {
                    $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
                }
            });
        }

        if (! in_array('check_ins', $skipTables, true)) {
            $schema->create('check_ins', function (Blueprint $table) use ($skipTables): void {
                $table->id();
                $table->unsignedBigInteger('employee_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('work_center_id')->nullable();
                $table->string('tipo')->default('entrada');
                $table->decimal('lat', 10, 7)->default(0);
                $table->decimal('lng', 10, 7)->default(0);
                $table->boolean('dentro_rango')->default(true);
                $table->boolean('validado')->nullable();
                $table->unsignedBigInteger('validado_por')->nullable();
                $table->timestamps();

                if (! in_array('users', $skipTables, true)) {
                    $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                    $table->foreign('validado_por')->references('id')->on('users')->nullOnDelete();
                }
            });
        }

        foreach ([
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
        ] as $table) {
            if (! in_array($table, $skipTables, true) && ! $schema->hasTable($table)) {
                $schema->create($table, function (Blueprint $blueprint): void {
                    $blueprint->id();
                });
            }
        }

        if (! in_array('migrations', $skipTables, true)) {
            $rows = [];
            foreach (glob(database_path('migrations/tenant/*.php')) ?: [] as $file) {
                $name = pathinfo($file, PATHINFO_FILENAME);
                if ($name === '2026_12_14_000000_apply_tenancy_to_tenant_schema') {
                    continue;
                }
                $rows[] = ['migration' => $name, 'batch' => 1];
            }
            if ($rows !== []) {
                $schema->getConnection()->table('migrations')->insert($rows);
            }
        }
    }

    private function seedLegacyData(): void
    {
        $db = DB::connection('legacy');

        $db->table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'guard_name' => 'web'],
            ['id' => 2, 'name' => 'revisor', 'guard_name' => 'web'],
            ['id' => 3, 'name' => 'consulta', 'guard_name' => 'web'],
        ]);
        $db->table('permissions')->insert([
            ['id' => 1, 'name' => 'ver_checadas', 'guard_name' => 'web'],
            ['id' => 2, 'name' => 'ver_auditoria', 'guard_name' => 'web'],
        ]);
        $db->table('role_has_permissions')->insert([
            ['role_id' => 1, 'permission_id' => 1],
            ['role_id' => 1, 'permission_id' => 2],
            ['role_id' => 2, 'permission_id' => 1],
        ]);

        $db->table('companies')->insert([
            ['id' => 1, 'nombre' => 'Empresa Legada', 'direccion' => 'Calle Vieja 10'],
        ]);

        $db->table('work_centers')->insert([
            [
                'id' => 1,
                'company_id' => 1,
                'nombre' => 'Sucursal Legada',
                'direccion' => 'Calle Vieja 10',
                'lat' => 20.1,
                'lng' => -103.1,
                'radio_metros' => 150,
                'activo' => true,
            ],
        ]);

        $db->table('employees')->insert([
            [
                'id' => 1,
                'numero_empleado' => 'LEG-001',
                'nombre' => 'Ana',
                'apellido_paterno' => 'Legada',
                'email' => 'ana.legada@test.test',
                'work_center_id' => 1,
                'activo' => true,
            ],
        ]);

        $hash = Hash::make('legacy-pass');

        $db->table('users')->insert([
            [
                'id' => 5,
                'name' => 'Administrador Legado',
                'email' => 'legacy.admin@test.test',
                'password' => $hash,
                'is_active' => true,
                'employee_id' => null,
            ],
            [
                'id' => 7,
                'name' => 'Revisor Legado',
                'email' => 'legacy.revisor@test.test',
                'password' => $hash,
                'is_active' => true,
                'employee_id' => 1,
            ],
        ]);

        $db->table('model_has_roles')->insert([
            ['role_id' => 1, 'model_type' => User::class, 'model_id' => 5],
            ['role_id' => 2, 'model_type' => User::class, 'model_id' => 7],
        ]);

        if ($db->getSchemaBuilder()->hasTable('check_ins')) {
            $db->table('check_ins')->insert([
                [
                    'id' => 1,
                    'employee_id' => 1,
                    'user_id' => 7,
                    'work_center_id' => 1,
                    'tipo' => 'entrada',
                    'lat' => 20.1,
                    'lng' => -103.1,
                    'dentro_rango' => true,
                    'validado' => true,
                    'validado_por' => 5,
                ],
            ]);
        }

        if ($db->getSchemaBuilder()->hasTable('devices')) {
            $db->table('devices')->insert([
                ['id' => 1, 'uuid' => 'legacy-device', 'modelo' => 'LegacyPhone', 'user_id' => 7, 'activo' => true],
            ]);
        }

        if ($db->getSchemaBuilder()->hasTable('leave_requests')) {
            $db->table('leave_requests')->insert([['id' => 1]]);
        }

        DB::purge('legacy');
    }

    private function service(): LegacyMigrationService
    {
        return app(LegacyMigrationService::class);
    }

    public function test_dry_run_produces_verified_backup_and_report_without_mutation(): void
    {
        $this->createLegacySchema();
        $this->seedLegacyData();

        $result = $this->service()->migrate(dryRun: true);

        $this->assertFalse($result['applied']);
        $this->assertTrue($result['backup']['verified']);
        $this->assertFileExists($result['backup']['path']);
        $this->assertSame($result['backup']['checksum'], hash_file('sha256', $result['backup']['path']));
        $this->assertSame(2, $result['report']['counts']['users']);
        $this->assertSame(1, $result['report']['counts']['employees']);
        $this->assertSame(1, $result['report']['counts']['check_ins']);
        $this->assertSame(1, $result['report']['counts']['work_centers']);

        $this->assertNull(Company::query()->where('slug', 'federacion-centro-sur')->first());
        $db = DB::connection('legacy');
        $this->assertSame(2, $db->table('users')->count());
        $this->assertTrue(Schema::connection('legacy')->hasTable('users'));
        $this->assertTrue(Schema::connection('legacy')->hasColumn('work_centers', 'company_id'));
    }

    public function test_dry_run_reports_orphans_and_duplicate_links(): void
    {
        $this->createLegacySchema();
        $this->seedLegacyData();

        $db = DB::connection('legacy');
        $db->statement('PRAGMA foreign_keys = OFF');
        $db->table('check_ins')->insert([
            ['id' => 50, 'employee_id' => 1, 'user_id' => 999, 'tipo' => 'salida'],
            ['id' => 51, 'employee_id' => 999, 'user_id' => 7, 'tipo' => 'salida'],
        ]);
        $db->table('users')->insert([
            ['id' => 8, 'name' => 'Huérfano', 'email' => 'huerfano@test.test', 'password' => 'x', 'is_active' => true, 'employee_id' => 999],
        ]);
        DB::purge('legacy');

        $result = $this->service()->migrate(dryRun: true);
        $orphans = $result['report']['orphans'];

        $this->assertSame(1, $orphans['checkins_user']);
        $this->assertSame(1, $orphans['checkins_employee']);
        $this->assertSame(1, $orphans['users_employee']);
        $this->assertTrue($result['report']['checks']['required_tables']);
    }

    public function test_successful_migration_preserves_users_roles_and_operational_data(): void
    {
        $this->createLegacySchema();
        $this->seedLegacyData();

        $result = $this->service()->migrate();

        $this->assertTrue($result['applied']);

        $company = Company::query()->where('slug', 'federacion-centro-sur')->firstOrFail();
        $this->assertSame('Federación Centro Sur', $company->nombre);
        $this->assertSame('checador', $company->db_name);
        $this->assertSame('active', $company->status);

        $admin = User::query()->find(5);
        $revisor = User::query()->find(7);
        $this->assertNotNull($admin);
        $this->assertNotNull($revisor);
        $this->assertSame('legacy.admin@test.test', $admin->email);
        $this->assertSame('Administrador Legado', $admin->name);
        $this->assertNull($admin->username);
        $this->assertFalse($admin->must_change_password);
        $this->assertTrue(Hash::check('legacy-pass', $admin->password));
        $this->assertTrue(Hash::check('legacy-pass', $revisor->password));
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue($revisor->hasRole('revisor'));

        $adminMembership = Membership::query()->where('user_id', 5)->where('company_id', $company->id)->firstOrFail();
        $revisorMembership = Membership::query()->where('user_id', 7)->where('company_id', $company->id)->firstOrFail();
        $this->assertSame('admin', $adminMembership->role);
        $this->assertTrue($adminMembership->active);
        $this->assertFalse($adminMembership->bootstrap_exception);
        $this->assertSame('revisor', $revisorMembership->role);
        $this->assertFalse($revisorMembership->bootstrap_exception);

        DB::purge('legacy');
        DB::purge('tenant');
        $db = DB::connection('legacy');

        $this->assertFalse(Schema::connection('legacy')->hasTable('users'));
        $this->assertFalse(Schema::connection('legacy')->hasTable('companies'));
        $this->assertFalse(Schema::connection('legacy')->hasColumn('work_centers', 'company_id'));
        $this->assertSame(1, $db->table('work_centers')->count());
        $this->assertSame(1, $db->table('employees')->count());
        $this->assertSame(1, $db->table('check_ins')->count());
        $this->assertSame(1, $db->table('leave_requests')->count());
        $this->assertSame(7, (int) $db->table('employees')->where('id', 1)->value('central_user_id'));

        $this->assertSame(2, DB::connection('central')->table('users')->count());

        // Legacy email/password login keeps working and resolves the migrated tenant.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'legacy.revisor@test.test',
            'password' => 'legacy-pass',
        ])->assertOk()->assertJsonPath('user.employee.numero_empleado', 'LEG-001');

        // The migrated tenant already has a colaborador, so the unlinked legacy
        // admin is denied on web/API until it is linked to a colaborador.
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin->fresh())
            ->get('/admin/work-centers')
            ->assertForbidden();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'legacy.admin@test.test',
            'password' => 'legacy-pass',
        ])->assertStatus(422);

        app(TenantManager::class)->connect($company);
        $linked = Employee::create([
            'numero_empleado' => 'LEG-ADMIN',
            'nombre' => 'Administrador',
            'apellido_paterno' => 'Legado',
            'activo' => true,
            'central_user_id' => $admin->getKey(),
        ]);
        $this->assertSame($admin->getKey(), $linked->central_user_id);
        app(TenantManager::class)->reset();

        $this->actingAs($admin->fresh())
            ->get('/admin/work-centers')
            ->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'legacy.admin@test.test',
            'password' => 'legacy-pass',
        ])->assertOk();
    }

    public function test_integrity_mismatch_aborts_without_mutation_and_restores_backup(): void
    {
        $this->createLegacySchema();
        $this->seedLegacyData();

        DB::connection('legacy')->table('users')->insert([
            ['id' => 8, 'name' => 'Huérfano', 'email' => 'huerfano@test.test', 'password' => 'x', 'is_active' => true, 'employee_id' => 999],
        ]);
        DB::purge('legacy');

        $usersBefore = 3;

        try {
            $this->service()->migrate();
            $this->fail('Expected integrity abort.');
        } catch (LegacyMigrationException) {
            $this->addToAssertionCount(1);
        }

        $this->assertNull(Company::query()->where('slug', 'federacion-centro-sur')->first());
        $this->assertSame(0, User::query()->count());
        $this->assertNotEmpty($this->backupDriver->restores);
        $this->assertFalse((bool) config('tenancy.enabled'));

        DB::purge('legacy');
        $this->assertSame($usersBefore, DB::connection('legacy')->table('users')->count());
        $this->assertTrue(Schema::connection('legacy')->hasTable('companies'));
    }

    public function test_missing_required_table_aborts_before_mutation(): void
    {
        $this->createLegacySchema(skipTables: ['check_ins']);
        $this->seedLegacyData();

        try {
            $this->service()->migrate();
            $this->fail('Expected integrity abort for missing table.');
        } catch (LegacyMigrationException $exception) {
            $this->assertStringContainsString('check_ins', $exception->getMessage());
        }

        $this->assertNull(Company::query()->where('slug', 'federacion-centro-sur')->first());
        $this->assertSame(0, User::query()->count());
    }

    public function test_failed_verification_restores_backup_and_cleans_central_records(): void
    {
        $this->createLegacySchema();
        $this->seedLegacyData();

        $this->mock(TenantMigrator::class, function ($mock): void {
            $mock->shouldReceive('migrate')->andThrow(new \RuntimeException('tenant migration boom'));
        });

        try {
            $this->service()->migrate();
            $this->fail('Expected migration failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('tenant migration boom', $exception->getMessage());
        }

        $this->assertNull(Company::query()->where('slug', 'federacion-centro-sur')->first());
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Membership::query()->count());
        $this->assertNotEmpty($this->backupDriver->restores);
        $this->assertFalse((bool) config('tenancy.enabled'));

        DB::purge('legacy');
        $this->assertTrue(Schema::connection('legacy')->hasTable('users'));
        $this->assertSame(2, DB::connection('legacy')->table('users')->count());
        $this->assertTrue(Schema::connection('legacy')->hasColumn('work_centers', 'company_id'));
    }

    public function test_restore_backup_verifies_checksum_and_restores_data(): void
    {
        $this->createLegacySchema();
        $this->seedLegacyData();

        $path = $this->legacyDatabasePath();
        $backupPath = dirname($path).'/manual-backup.sql';
        $checksum = $this->backupDriver->backup('checador', $backupPath);

        DB::connection('legacy')->table('users')->where('id', 5)->delete();
        $this->assertSame(1, DB::connection('legacy')->table('users')->count());
        DB::purge('legacy');
        DB::purge('tenant');

        try {
            $this->service()->restoreBackup($backupPath, 'wrong-checksum');
            $this->fail('Expected checksum mismatch.');
        } catch (LegacyMigrationException) {
            $this->addToAssertionCount(1);
        }

        $this->service()->restoreBackup($backupPath, $checksum);

        $this->assertSame(2, DB::connection('legacy')->table('users')->count());
        $this->assertFileExists($backupPath);
    }

    public function test_command_dry_run_and_success_paths(): void
    {
        $this->createLegacySchema();
        $this->seedLegacyData();

        $this->artisan('tenancy:migrate-legacy', ['--dry-run' => true])
            ->assertExitCode(0);

        $this->assertNull(Company::query()->where('slug', 'federacion-centro-sur')->first());

        $this->artisan('tenancy:migrate-legacy')
            ->assertExitCode(0);

        $this->assertNotNull(Company::query()->where('slug', 'federacion-centro-sur')->first());
    }

    public function test_command_fails_on_integrity_mismatch(): void
    {
        $this->createLegacySchema();
        $this->seedLegacyData();
        DB::connection('legacy')->table('users')->insert([
            ['id' => 8, 'name' => 'Huérfano', 'email' => 'huerfano@test.test', 'password' => 'x', 'is_active' => true, 'employee_id' => 999],
        ]);
        DB::purge('legacy');

        $this->artisan('tenancy:migrate-legacy')
            ->assertExitCode(1);

        $this->assertNull(Company::query()->where('slug', 'federacion-centro-sur')->first());
    }

    public function test_dry_run_and_migration_work_with_unmigrated_central_database(): void
    {
        config([
            'database.connections.central' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('central');

        $this->createLegacySchema();
        $this->seedLegacyData();

        $dryRun = $this->service()->migrate(dryRun: true);

        $this->assertFalse($dryRun['applied']);
        $this->assertFalse(Schema::connection('central')->hasTable('companies'));
        $this->assertFalse(Schema::connection('central')->hasTable('users'));

        $result = $this->service()->migrate();

        $this->assertTrue($result['applied']);
        $this->assertTrue(Schema::connection('central')->hasTable('companies'));
        $this->assertSame(
            'active',
            Company::query()->where('slug', 'federacion-centro-sur')->value('status'),
        );
    }
}
