<?php

namespace Tests\Feature\Tenancy;

use App\Jobs\CalculateWorkdayJob;
use App\Models\CheckIn;
use App\Models\Company;
use App\Models\Employee;
use App\Models\WorkCenter;
use App\Models\WorkdayCalculation;
use App\Services\WorkdayEngine;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class BackgroundCommandsTest extends TestCase
{
    use InteractsWithTenancy;

    /**
     * @return array{company: Company, employee: Employee}
     */
    private function seedTenant(Company $company, string $numero, string $checkinDate = '2026-12-14 08:30:00'): array
    {
        return app(TenantManager::class)->runFor($company, function () use ($company, $numero, $checkinDate): array {
            $center = WorkCenter::create([
                'nombre' => 'Centro '.$numero,
                'lat' => 20.1,
                'lng' => -103.1,
                'radio_metros' => 100,
                'activo' => true,
            ]);

            $employee = Employee::create([
                'numero_empleado' => $numero,
                'nombre' => 'Trabajador',
                'apellido_paterno' => $numero,
                'work_center_id' => $center->id,
                'hora_entrada' => '08:00:00',
                'hora_salida' => '16:00:00',
                'activo' => true,
            ]);

            CheckIn::create([
                'employee_id' => $employee->id,
                'user_id' => 1,
                'work_center_id' => $center->id,
                'tipo' => 'entrada',
                'lat' => 20.1,
                'lng' => -103.1,
                'dentro_rango' => true,
                'fecha_dispositivo' => $checkinDate,
                'clasificacion_horario' => null,
            ]);

            CheckIn::create([
                'employee_id' => $employee->id,
                'user_id' => 1,
                'work_center_id' => $center->id,
                'tipo' => 'salida',
                'lat' => 20.1,
                'lng' => -103.1,
                'dentro_rango' => true,
                'fecha_dispositivo' => '2026-12-14 16:00:00',
                'clasificacion_horario' => null,
            ]);

            return ['company' => $company, 'employee' => $employee];
        });
    }

    public function test_workday_calculate_requires_explicit_tenant(): void
    {
        $this->seedTenant($this->defaultCompany, 'CALC-A');

        app(TenantManager::class)->reset();

        $this->artisan('workday:calculate', ['--date' => '2026-12-14'])->assertExitCode(1);

        app(TenantManager::class)->connect($this->defaultCompany);
        $this->assertSame(0, WorkdayCalculation::query()->count());
    }

    public function test_workday_calculate_runs_for_single_and_all_tenants(): void
    {
        $this->seedTenant($this->defaultCompany, 'CALC-A');
        $companyB = $this->createTenantCompany('calc-b', 'Calc B');
        $this->seedTenant($companyB, 'CALC-B');

        app(TenantManager::class)->reset();

        $this->artisan('workday:calculate', [
            '--tenant' => 'default-coop',
            '--date' => '2026-12-14',
        ])->assertExitCode(0);

        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertTrue(DB::connection('central')->getSchemaBuilder()->hasTable('migrations'));

        $countA = app(TenantManager::class)->runFor($this->defaultCompany, fn () => WorkdayCalculation::query()->count());
        $countB = app(TenantManager::class)->runFor($companyB, fn () => WorkdayCalculation::query()->count());
        $this->assertSame(1, $countA);
        $this->assertSame(0, $countB);

        $this->artisan('workday:calculate', [
            '--all-tenants' => true,
            '--date' => '2026-12-14',
        ])->assertExitCode(0);

        $countB = app(TenantManager::class)->runFor($companyB, fn () => WorkdayCalculation::query()->count());
        $this->assertSame(1, $countB);
        $this->assertSame('central', DB::getDefaultConnection());
    }

    public function test_workday_calculate_rejects_unknown_tenant(): void
    {
        $this->artisan('workday:calculate', [
            '--tenant' => 'does-not-exist',
            '--date' => '2026-12-14',
        ])->assertExitCode(1);
    }

    public function test_reclasificar_requires_tenant_and_scopes_work(): void
    {
        $this->seedTenant($this->defaultCompany, 'REC-A');
        $companyB = $this->createTenantCompany('rec-b', 'Rec B');
        $this->seedTenant($companyB, 'REC-B');

        app(TenantManager::class)->reset();

        $this->artisan('checkins:reclasificar')->assertExitCode(1);

        $this->artisan('checkins:reclasificar', ['--tenant' => 'default-coop'])->assertExitCode(0);

        $classA = app(TenantManager::class)->runFor($this->defaultCompany, fn () => CheckIn::query()->where('tipo', 'entrada')->value('clasificacion_horario'));
        $classB = app(TenantManager::class)->runFor($companyB, fn () => CheckIn::query()->where('tipo', 'entrada')->value('clasificacion_horario'));

        $this->assertSame(CheckIn::CLASIFICACION_TARDE, $classA);
        $this->assertNull($classB);

        $this->artisan('checkins:reclasificar', ['--all-tenants' => true])->assertExitCode(0);

        $classB = app(TenantManager::class)->runFor($companyB, fn () => CheckIn::query()->where('tipo', 'entrada')->value('clasificacion_horario'));
        $this->assertSame(CheckIn::CLASIFICACION_TARDE, $classB);
        $this->assertSame('central', DB::getDefaultConnection());
    }

    public function test_corregir_zona_horaria_requires_tenant_and_applies_only_target(): void
    {
        config(['app.timezone' => 'America/Mexico_City']);

        $this->seedTenant($this->defaultCompany, 'TZ-A', '2026-12-14 14:00:00');
        $companyB = $this->createTenantCompany('tz-b', 'TZ B');
        $this->seedTenant($companyB, 'TZ-B', '2026-12-14 14:00:00');

        $idA = app(TenantManager::class)->runFor($this->defaultCompany, fn () => CheckIn::query()->orderBy('id')->value('id'));
        $idB = app(TenantManager::class)->runFor($companyB, fn () => CheckIn::query()->orderBy('id')->value('id'));

        app(TenantManager::class)->reset();

        $this->artisan('checkins:corregir-zona-horaria', [
            '--id' => [$idA],
            '--apply' => true,
        ])->assertExitCode(1);

        $this->artisan('checkins:corregir-zona-horaria', [
            '--tenant' => 'default-coop',
            '--id' => [$idA],
            '--apply' => true,
        ])->assertExitCode(0);

        $rawA = app(TenantManager::class)->runFor($this->defaultCompany, fn () => (string) CheckIn::query()->findOrFail($idA)->getRawOriginal('fecha_dispositivo'));
        $rawB = app(TenantManager::class)->runFor($companyB, fn () => (string) CheckIn::query()->findOrFail($idB)->getRawOriginal('fecha_dispositivo'));

        $this->assertSame('2026-12-14 08:00:00', $rawA);
        $this->assertSame('2026-12-14 14:00:00', $rawB);
        $this->assertSame('central', DB::getDefaultConnection());
    }

    public function test_job_opens_target_tenant_explicitly_and_resets(): void
    {
        $a = $this->seedTenant($this->defaultCompany, 'JOB-A');
        $companyB = $this->createTenantCompany('job-b', 'Job B');
        $this->seedTenant($companyB, 'JOB-B');

        app(TenantManager::class)->reset();

        $job = new CalculateWorkdayJob((int) $a['company']->getKey(), (int) $a['employee']->getKey(), '2026-12-14');
        $job->handle(app(TenantManager::class), app(WorkdayEngine::class));

        $this->assertSame('central', DB::getDefaultConnection());

        $countA = app(TenantManager::class)->runFor($this->defaultCompany, fn () => WorkdayCalculation::query()->count());
        $countB = app(TenantManager::class)->runFor($companyB, fn () => WorkdayCalculation::query()->count());
        $this->assertSame(1, $countA);
        $this->assertSame(0, $countB);
        $this->assertSame('central', DB::getDefaultConnection());
    }

    public function test_job_with_missing_tenant_fails_safe_without_writes(): void
    {
        $this->seedTenant($this->defaultCompany, 'JOB-MISSING');
        app(TenantManager::class)->reset();

        $centralCompaniesBefore = Company::query()->count();
        $centralUsersBefore = DB::connection('central')->table('users')->count();

        $job = new CalculateWorkdayJob(999999, 1, '2026-12-14');

        try {
            $job->handle(app(TenantManager::class), app(WorkdayEngine::class));
            $this->fail('Expected missing tenant failure.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame($centralCompaniesBefore, Company::query()->count());
        $this->assertSame($centralUsersBefore, DB::connection('central')->table('users')->count());
        $this->assertSame('central', DB::getDefaultConnection());

        $countA = app(TenantManager::class)->runFor($this->defaultCompany, fn () => WorkdayCalculation::query()->count());
        $this->assertSame(0, $countA);
    }
}
