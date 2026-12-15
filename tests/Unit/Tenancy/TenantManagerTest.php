<?php

namespace Tests\Unit\Tenancy;

use App\Models\Company;
use App\Models\Employee;
use App\Models\WorkCenter;
use App\Tenancy\MysqlTenantDatabaseDriver;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class TenantManagerTest extends TestCase
{
    use InteractsWithTenancy;

    public function test_connect_switches_default_connection_and_context_to_tenant(): void
    {
        $manager = app(TenantManager::class);
        $company = $this->defaultCompany;

        $manager->connect($company, 42, 'admin');

        $this->assertSame('tenant', DB::getDefaultConnection());
        $this->assertInstanceOf(TenantContext::class, $manager->context());
        $this->assertSame($company->id, $manager->context()->companyId);
        $this->assertSame(42, $manager->context()->userId);
        $this->assertSame('admin', $manager->context()->role);
        $this->assertSame($company->id, $manager->connectedCompany()?->id);
        $this->assertSame(
            $manager->tenantDatabasePath($company->db_name),
            config('database.connections.tenant.database'),
        );
    }

    public function test_reset_clears_context_and_restores_central_connection(): void
    {
        $manager = app(TenantManager::class);
        $manager->connect($this->defaultCompany, 7, 'revisor');

        $manager->reset();

        $this->assertNull($manager->context());
        $this->assertNull($manager->connectedCompany());
        $this->assertSame('central', DB::getDefaultConnection());
    }

    public function test_sequential_connections_use_their_own_tenant_database(): void
    {
        $manager = app(TenantManager::class);
        $companyA = $this->defaultCompany;
        $companyB = $this->createTenantCompany('coop-b', 'Cooperativa B');

        $manager->connect($companyA);
        $centerA = WorkCenter::create([
            'nombre' => 'Centro A',
            'lat' => 20.1,
            'lng' => -103.1,
            'radio_metros' => 100,
            'activo' => true,
        ]);

        $manager->reset();
        $manager->connect($companyB);
        $centerB = WorkCenter::create([
            'nombre' => 'Centro B',
            'lat' => 20.2,
            'lng' => -103.2,
            'radio_metros' => 100,
            'activo' => true,
        ]);

        $this->assertSame($centerB->id, WorkCenter::query()->firstOrFail()->id);
        $this->assertNotSame($companyA->db_name, $companyB->db_name);

        $manager->reset();
        $manager->connect($companyA);

        $this->assertSame($centerA->id, WorkCenter::query()->firstOrFail()->id);
        $this->assertDatabaseMissing('work_centers', ['nombre' => 'Centro B']);
    }

    public function test_run_for_returns_callback_result_and_resets_after(): void
    {
        $manager = app(TenantManager::class);
        $company = $this->createTenantCompany('coop-run-for', 'Cooperativa Run');
        $manager->reset();

        $result = $manager->runFor($company, function () use ($manager): string {
            $this->assertSame('tenant', DB::getDefaultConnection());
            $this->assertSame($manager->context()?->companyId, $manager->connectedCompany()?->id);

            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertNull($manager->context());
        $this->assertSame('central', DB::getDefaultConnection());
    }

    public function test_run_for_resets_even_when_callback_throws(): void
    {
        $manager = app(TenantManager::class);
        $company = $this->createTenantCompany('coop-throw', 'Cooperativa Throw');
        $manager->reset();

        try {
            $manager->runFor($company, function (): never {
                throw new \RuntimeException('boom');
            });
            $this->fail('Expected exception was not thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('boom', $exception->getMessage());
        }

        $this->assertNull($manager->context());
        $this->assertSame('central', DB::getDefaultConnection());
    }

    public function test_run_for_isolates_tenants_sequentially(): void
    {
        $manager = app(TenantManager::class);
        $companyA = $this->createTenantCompany('coop-iso-a', 'Aislada A');
        $companyB = $this->createTenantCompany('coop-iso-b', 'Aislada B');
        $manager->reset();

        $manager->runFor($companyA, function (): void {
            Employee::create([
                'numero_empleado' => 'A-001',
                'nombre' => 'Ana',
                'apellido_paterno' => 'A',
                'activo' => true,
            ]);
        });

        $manager->runFor($companyB, function (): void {
            Employee::create([
                'numero_empleado' => 'B-001',
                'nombre' => 'Beto',
                'apellido_paterno' => 'B',
                'activo' => true,
            ]);
        });

        $manager->runFor($companyA, function (): void {
            $this->assertSame(['A-001'], Employee::query()->pluck('numero_empleado')->all());
        });

        $manager->runFor($companyB, function (): void {
            $this->assertSame(['B-001'], Employee::query()->pluck('numero_empleado')->all());
        });
    }

    public function test_database_identifier_validation_accepts_valid_names(): void
    {
        MysqlTenantDatabaseDriver::assertValidIdentifier('checador_coop_01');

        $this->expectNotToPerformAssertions();
    }

    public function test_database_identifier_validation_rejects_unsafe_names(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MysqlTenantDatabaseDriver::assertValidIdentifier('checador; DROP DATABASE checador');
    }

    public function test_connect_read_only_configures_tenant_connection_without_changing_default(): void
    {
        $manager = app(TenantManager::class);
        $company = $this->createTenantCompany('coop-readonly', 'Solo Lectura');

        $employeeId = $manager->runFor($company, fn (): int => Employee::create([
            'numero_empleado' => 'RO-001',
            'nombre' => 'Lectura',
            'apellido_paterno' => 'Solo',
            'activo' => true,
        ])->getKey());

        $manager->reset();
        $manager->connectReadOnly($company);

        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertSame($company->getKey(), $manager->connectedCompany()?->getKey());
        $this->assertSame($company->getKey(), $manager->context()?->companyId);
        $this->assertSame('super_admin', $manager->context()?->role);
        $this->assertSame($company->db_name, $manager->context()?->dbName);
        $this->assertSame(
            $manager->tenantDatabasePath($company->db_name),
            config('database.connections.tenant.database'),
        );
        $this->assertSame($employeeId, Employee::query()->find($employeeId)?->getKey());

        $manager->reset();

        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertNull($manager->context());
        $this->assertNull($manager->connectedCompany());
    }

    public function test_connection_is_not_switched_when_tenancy_disabled(): void
    {
        $manager = app(TenantManager::class);
        $manager->reset();
        config(['tenancy.enabled' => false]);
        DB::setDefaultConnection('central');
        $company = Company::create([
            'nombre' => 'Legacy',
            'slug' => 'legacy',
            'db_name' => 'legacy_db',
            'status' => 'active',
        ]);

        $manager->connect($company);

        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertSame($company->id, $manager->connectedCompany()?->id);
    }
}
