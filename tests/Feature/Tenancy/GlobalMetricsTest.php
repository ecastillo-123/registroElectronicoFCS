<?php

namespace Tests\Feature\Tenancy;

use App\Models\CheckIn;
use App\Models\Company;
use App\Models\Device;
use App\Models\Employee;
use App\Models\WorkCenter;
use App\Services\GlobalMetricsService;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class GlobalMetricsTest extends TestCase
{
    use InteractsWithTenancy;

    /**
     * @return array{employees: int, work_centers: int, check_ins: int, devices: int, audit_events: int}
     */
    private function seedTenantData(Company $company, int $employees): array
    {
        $metrics = app(GlobalMetricsService::class);

        return app(TenantManager::class)->runFor($company, function () use ($employees): array {
            $center = WorkCenter::create([
                'nombre' => 'Centro '.bin2hex(random_bytes(2)),
                'lat' => 20.1,
                'lng' => -103.1,
                'radio_metros' => 100,
                'activo' => true,
            ]);

            for ($i = 0; $i < $employees; $i++) {
                $employee = Employee::create([
                    'numero_empleado' => 'EMP-'.bin2hex(random_bytes(3)),
                    'nombre' => 'Emp',
                    'apellido_paterno' => (string) $i,
                    'work_center_id' => $center->id,
                    'activo' => true,
                ]);

                CheckIn::create([
                    'employee_id' => $employee->id,
                    'user_id' => 999,
                    'work_center_id' => $center->id,
                    'tipo' => 'entrada',
                    'lat' => 20.1,
                    'lng' => -103.1,
                    'dentro_rango' => true,
                ]);

                Device::create([
                    'uuid' => 'dev-'.bin2hex(random_bytes(4)),
                    'user_id' => 999,
                    'activo' => true,
                ]);
            }

            return [
                'employees' => Employee::query()->count(),
                'work_centers' => WorkCenter::query()->count(),
                'check_ins' => CheckIn::query()->count(),
                'devices' => Device::query()->count(),
                'audit_events' => DB::connection('tenant')->table('audit_events')->count(),
            ];
        });
    }

    public function test_snapshot_aggregates_read_only_counts_across_active_tenants(): void
    {
        $companyA = $this->defaultCompany;
        $companyB = $this->createTenantCompany('metrics-b', 'Métricas B');
        $companyInactive = Company::create([
            'nombre' => 'Inactiva',
            'slug' => 'metrics-inactive',
            'db_name' => 'tenant_metrics_inactive',
            'status' => 'provisioning',
        ]);

        $beforeA = $this->seedTenantData($companyA, 2);
        $beforeB = $this->seedTenantData($companyB, 1);

        $centralBefore = [
            'companies' => Company::query()->count(),
            'users' => DB::connection('central')->table('users')->count(),
            'memberships' => DB::connection('central')->table('user_company')->count(),
        ];

        app(TenantManager::class)->reset();

        $snapshot = app(GlobalMetricsService::class)->snapshot();

        $bySlug = collect($snapshot['companies'])->keyBy('slug');

        $this->assertCount(2, $snapshot['companies']);
        $this->assertTrue($bySlug['default-coop']['available']);
        $this->assertSame(2, $bySlug['default-coop']['employees']);
        $this->assertSame(1, $bySlug['default-coop']['work_centers']);
        $this->assertSame(2, $bySlug['default-coop']['check_ins']);
        $this->assertSame(2, $bySlug['default-coop']['devices']);
        $this->assertTrue($bySlug['metrics-b']['available']);
        $this->assertSame(1, $bySlug['metrics-b']['employees']);
        $this->assertSame(3, $snapshot['totals']['employees']);
        $this->assertSame(3, $snapshot['totals']['check_ins']);
        $this->assertSame(3, $snapshot['totals']['devices']);

        $afterA = $this->seedTenantData($companyA, 0);
        $afterB = $this->seedTenantData($companyB, 0);

        // seedTenantData(0) adds one work center; compare operational counts are not mutated by snapshot
        $this->assertSame($beforeA['employees'], $afterA['employees']);
        $this->assertSame($beforeA['check_ins'], $afterA['check_ins']);
        $this->assertSame($beforeA['devices'], $afterA['devices']);
        $this->assertSame($beforeA['audit_events'], $afterA['audit_events']);
        $this->assertSame($beforeB['employees'], $afterB['employees']);
        $this->assertSame($beforeB['check_ins'], $afterB['check_ins']);
        $this->assertSame($beforeB['devices'], $afterB['devices']);
        $this->assertSame($beforeB['audit_events'], $afterB['audit_events']);

        $this->assertSame($centralBefore, [
            'companies' => Company::query()->count(),
            'users' => DB::connection('central')->table('users')->count(),
            'memberships' => DB::connection('central')->table('user_company')->count(),
        ]);
        $this->assertSame('central', DB::getDefaultConnection());
    }

    public function test_unavailable_tenant_is_reported_without_breaking_others(): void
    {
        $companyA = $this->defaultCompany;
        $this->seedTenantData($companyA, 1);

        $broken = Company::create([
            'nombre' => 'Rota',
            'slug' => 'metrics-broken',
            'db_name' => 'tenant_missing_file',
            'status' => 'active',
        ]);

        app(TenantManager::class)->reset();

        $snapshot = app(GlobalMetricsService::class)->snapshot();
        $bySlug = collect($snapshot['companies'])->keyBy('slug');

        $this->assertFalse($bySlug['metrics-broken']['available']);
        $this->assertTrue($bySlug['default-coop']['available']);
        $this->assertSame(1, $snapshot['totals']['employees']);
        $this->assertSame('central', DB::getDefaultConnection());
    }
}
