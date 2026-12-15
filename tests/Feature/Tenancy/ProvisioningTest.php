<?php

namespace Tests\Feature\Tenancy;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\User;
use App\Tenancy\MysqlTenantDatabaseDriver;
use App\Tenancy\TenantDatabaseDriver;
use App\Tenancy\TenantMigrator;
use App\Tenancy\TenantProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Support\FakeTenantDatabaseDriver;
use Tests\TestCase;

class ProvisioningTest extends TestCase
{
    use InteractsWithTenancy;

    private FakeTenantDatabaseDriver $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeTenantDatabaseDriver;
        $this->app->instance(TenantDatabaseDriver::class, $this->driver);
    }

    private function provisioner(): TenantProvisioner
    {
        return app(TenantProvisioner::class);
    }

    public function test_provisioning_creates_tenant_database_migrations_and_bootstrap_admin(): void
    {
        $result = $this->provisioner()->provisionNew([
            'nombre' => 'Cooperativa Norte',
            'direccion' => 'Calle Norte 100',
            'slug' => 'coop-norte',
            'db_name' => 'checador_coop_norte',
        ]);

        $company = $result['company'];
        $admin = $result['admin'];
        $password = $result['password'];

        $this->assertSame('active', $company->status);
        $this->assertSame('coop-norte', $company->slug);
        $this->assertSame('checador_coop_norte', $company->db_name);
        $this->assertSame(['checador_coop_norte'], $this->driver->created);
        $this->assertTrue($this->driver->exists('checador_coop_norte'));

        $this->assertTrue($result['created']);
        $this->assertSame('coop-norte-admin', $admin->username);
        $this->assertSame(8, strlen($password));
        $this->assertTrue(Hash::check($password, $admin->password));
        $this->assertTrue($admin->must_change_password);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->hasRole('admin'));

        $membership = Membership::query()
            ->where('user_id', $admin->getKey())
            ->where('company_id', $company->getKey())
            ->first();

        $this->assertNotNull($membership);
        $this->assertSame('admin', $membership->role);
        $this->assertTrue($membership->active);

        $this->connectTenant($company);

        foreach (['work_centers', 'employees', 'devices', 'check_ins', 'leave_requests', 'audit_events'] as $table) {
            $this->assertTrue(Schema::connection('tenant')->hasTable($table), "Tenant table missing: {$table}");
        }

        $this->assertGreaterThan(0, DB::connection('tenant')->table('migrations')->count());
        $this->assertSame(0, Employee::query()->count());
    }

    public function test_bootstrap_username_always_includes_company_slug(): void
    {
        $result = $this->provisioner()->provisionNew([
            'nombre' => 'Cooperativa Sur',
            'slug' => 'coop-sur',
            'db_name' => 'checador_coop_sur',
        ]);

        $this->assertSame('coop-sur-admin', $result['admin']->username);
        $this->assertTrue(Hash::check($result['password'], $result['admin']->password));
    }

    public function test_bootstrap_username_collision_appends_suffix(): void
    {
        User::create([
            'name' => 'Existing Admin',
            'username' => 'coop-sur-admin',
            'email' => 'existing_admin@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $result = $this->provisioner()->provisionNew([
            'nombre' => 'Cooperativa Sur',
            'slug' => 'coop-sur',
            'db_name' => 'checador_coop_sur',
        ]);

        $this->assertSame('coop-sur-admin-2', $result['admin']->username);
        $this->assertTrue(Hash::check($result['password'], $result['admin']->password));
    }

    public function test_provisioning_rejects_slug_collision_before_creating_database(): void
    {
        $this->provisioner()->provisionNew([
            'nombre' => 'Cooperativa Uno',
            'slug' => 'coop-uno',
            'db_name' => 'checador_coop_uno',
        ]);

        $companiesBefore = Company::query()->count();
        $createdBefore = $this->driver->created;

        try {
            $this->provisioner()->provisionNew([
                'nombre' => 'Cooperativa Duplicada',
                'slug' => 'coop-uno',
                'db_name' => 'checador_coop_duplicada',
            ]);
            $this->fail('Expected collision validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('slug', $exception->errors());
        }

        $this->assertSame($companiesBefore, Company::query()->count());
        $this->assertSame($createdBefore, $this->driver->created);
    }

    public function test_provisioning_rejects_database_name_collision_before_creating_database(): void
    {
        $this->provisioner()->provisionNew([
            'nombre' => 'Cooperativa Uno',
            'slug' => 'coop-uno',
            'db_name' => 'checador_coop_uno',
        ]);

        $createdBefore = $this->driver->created;

        try {
            $this->provisioner()->provisionNew([
                'nombre' => 'Cooperativa Dos',
                'slug' => 'coop-dos',
                'db_name' => 'checador_coop_uno',
            ]);
            $this->fail('Expected collision validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('db_name', $exception->errors());
        }

        $this->assertSame($createdBefore, $this->driver->created);
    }

    public function test_provisioning_rejects_invalid_database_identifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->provisioner()->provisionNew([
            'nombre' => 'Cooperativa Mala',
            'slug' => 'coop-mala',
            'db_name' => 'bad-name;drop',
        ]);
    }

    public function test_retry_on_active_company_is_idempotent(): void
    {
        $result = $this->provisioner()->provisionNew([
            'nombre' => 'Cooperativa Idem',
            'slug' => 'coop-idem',
            'db_name' => 'checador_coop_idem',
        ]);

        $company = $result['company'];
        $createdCount = count($this->driver->created);
        $usersCount = User::query()->count();
        $membershipsCount = Membership::query()->count();

        $retry = $this->provisioner()->provision($company);

        $this->assertFalse($retry['created']);
        $this->assertNull($retry['password']);
        $this->assertSame($result['admin']->getKey(), $retry['admin']->getKey());
        $this->assertSame($createdCount, count($this->driver->created));
        $this->assertSame($usersCount, User::query()->count());
        $this->assertSame($membershipsCount, Membership::query()->count());
        $this->assertSame('active', $company->fresh()->status);
    }

    public function test_partial_failure_is_compensated_and_company_marked_failed(): void
    {
        $this->mock(TenantMigrator::class, function ($mock): void {
            $mock->shouldReceive('migrate')->andThrow(new \RuntimeException('migration failed'));
        });

        $usersBefore = User::query()->count();
        $membershipsBefore = Membership::query()->count();

        try {
            $this->provisioner()->provisionNew([
                'nombre' => 'Cooperativa Fallida',
                'slug' => 'coop-fallida',
                'db_name' => 'checador_coop_fallida',
            ]);
            $this->fail('Expected provisioning failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('migration failed', $exception->getMessage());
        }

        $company = Company::query()->where('slug', 'coop-fallida')->firstOrFail();
        $this->assertSame('failed', $company->status);
        $this->assertSame(['checador_coop_fallida'], $this->driver->created);
        $this->assertSame(['checador_coop_fallida'], $this->driver->dropped);
        $this->assertFalse($this->driver->exists('checador_coop_fallida'));
        $this->assertSame($usersBefore, User::query()->count());
        $this->assertSame($membershipsBefore, Membership::query()->count());
        $this->assertSame(0, Membership::query()->where('company_id', $company->getKey())->count());
    }

    public function test_identifier_validation_contract_matches_driver(): void
    {
        MysqlTenantDatabaseDriver::assertValidIdentifier('checador_valid_01');

        $this->expectException(\InvalidArgumentException::class);
        MysqlTenantDatabaseDriver::assertValidIdentifier('UPPERCASE');
    }
}
