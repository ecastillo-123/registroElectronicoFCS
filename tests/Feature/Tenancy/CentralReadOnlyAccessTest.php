<?php

namespace Tests\Feature\Tenancy;

use App\Models\CheckIn;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkCenter;
use App\Tenancy\CentralTenantContext;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class CentralReadOnlyAccessTest extends TestCase
{
    use InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
    }

    private function superAdmin(): User
    {
        $user = User::create([
            'name' => 'Super Admin',
            'username' => 'super_root_'.bin2hex(random_bytes(3)),
            'email' => 'super_root_'.bin2hex(random_bytes(3)).'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('super_admin');

        return $user;
    }

    private function seedTenantEmployee(Company $company, string $numeroEmpleado, int $userId): Employee
    {
        return app(TenantManager::class)->runFor($company, function () use ($numeroEmpleado, $userId): Employee {
            $center = WorkCenter::create([
                'nombre' => 'Centro '.$numeroEmpleado,
                'lat' => 20.659698,
                'lng' => -103.349609,
                'radio_metros' => 150,
                'activo' => true,
            ]);

            $employee = Employee::create([
                'numero_empleado' => $numeroEmpleado,
                'nombre' => 'Colaborador',
                'apellido_paterno' => $numeroEmpleado,
                'work_center_id' => $center->getKey(),
                'activo' => true,
            ]);

            CheckIn::create([
                'employee_id' => $employee->getKey(),
                'user_id' => $userId,
                'work_center_id' => $center->getKey(),
                'tipo' => CheckIn::TIPO_ENTRADA,
                'lat' => 20.659698,
                'lng' => -103.349609,
                'dentro_rango' => true,
                'fecha_dispositivo' => '2026-09-10 08:00:00',
            ]);

            return $employee;
        });
    }

    public function test_selected_company_uses_session_and_falls_back_to_first_active(): void
    {
        $context = app(CentralTenantContext::class);
        $second = $this->createTenantCompany('coop-second', 'Cooperativa Segunda');
        $inactive = Company::create([
            'nombre' => 'Cooperativa Inactiva',
            'slug' => 'coop-inactive-selection',
            'db_name' => 'tenant_coop_inactive_selection',
            'status' => 'provisioning',
        ]);

        $this->assertSame($this->defaultCompany->getKey(), $context->selectedCompany()?->getKey());

        $context->setCompany($second);
        $this->assertSame($second->getKey(), session(CentralTenantContext::SESSION_KEY));
        $this->assertSame($second->getKey(), $context->selectedCompany()?->getKey());

        $context->setCompany($inactive->getKey());
        $this->assertSame($this->defaultCompany->getKey(), $context->selectedCompany()?->getKey());

        session([CentralTenantContext::SESSION_KEY => 999999]);
        $this->assertSame($this->defaultCompany->getKey(), $context->selectedCompany()?->getKey());
    }

    public function test_selected_company_returns_null_when_no_active_company_exists(): void
    {
        Company::query()->update(['status' => 'provisioning']);

        $this->assertNull(app(CentralTenantContext::class)->selectedCompany());
    }

    public function test_central_report_route_works_for_super_admin_using_selected_tenant_data(): void
    {
        $superAdmin = $this->superAdmin();
        $company = $this->createTenantCompany('coop-central-report', 'Cooperativa Reporte');
        $employee = $this->seedTenantEmployee($company, 'EMP-CENTRAL-1', $superAdmin->getKey());
        app(CentralTenantContext::class)->setCompany($company);

        app(TenantManager::class)->reset();

        $this->actingAs($superAdmin)
            ->withSession([CentralTenantContext::SESSION_KEY => $company->getKey()])
            ->get(route('central.reportes.generar', [
                'tipo' => 'asistencia',
                'formato' => 'imprimir',
                'modo' => 'periodo',
                'desde' => '2026-09-01',
                'hasta' => '2026-09-30',
                'employee_id' => $employee->getKey(),
            ]))
            ->assertOk()
            ->assertSee('Reporte de Asistencia')
            ->assertSee('EMP-CENTRAL-1');

        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertNull(app(TenantManager::class)->context());
    }

    public function test_central_expediente_pdf_route_works_for_super_admin_using_selected_tenant_data(): void
    {
        $superAdmin = $this->superAdmin();
        $company = $this->createTenantCompany('coop-central-expediente', 'Cooperativa Expediente');
        $employee = $this->seedTenantEmployee($company, 'EMP-EXPEDIENTE-1', $superAdmin->getKey());

        app(TenantManager::class)->reset();

        $response = $this->actingAs($superAdmin)
            ->withSession([CentralTenantContext::SESSION_KEY => $company->getKey()])
            ->get(route('central.expediente.pdf', [
                'employee_id' => $employee->getKey(),
                'from' => '2026-09-01',
                'to' => '2026-09-30',
            ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertNull(app(TenantManager::class)->context());
    }

    public function test_coop_admin_is_forbidden_on_central_report_route(): void
    {
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'coop_central_route_denied',
        ]);

        $this->actingAs($admin)
            ->get(route('central.reportes.generar', [
                'tipo' => 'asistencia',
                'formato' => 'imprimir',
                'modo' => 'periodo',
            ]))
            ->assertForbidden();
    }

    public function test_central_reports_and_expediente_pages_render_for_super_admin(): void
    {
        $superAdmin = $this->superAdmin();
        $company = $this->createTenantCompany('coop-pages', 'Cooperativa Páginas');
        $this->seedTenantEmployee($company, 'EMP-PAGES-1', $superAdmin->getKey());
        $this->seedTenantEmployee($this->defaultCompany, 'EMP-DEFAULT-1', $superAdmin->getKey());

        app(TenantManager::class)->reset();

        $this->actingAs($superAdmin)
            ->withSession([CentralTenantContext::SESSION_KEY => $company->getKey()])
            ->get('/central/reportes')
            ->assertOk()
            ->assertSee('Cooperativa: Cooperativa Páginas · Solo consulta')
            ->assertSee('EMP-PAGES-1')
            ->assertDontSee('EMP-DEFAULT-1')
            ->assertSee('/central/reportes/generar', false);

        $this->actingAs($superAdmin)
            ->withSession([CentralTenantContext::SESSION_KEY => $company->getKey()])
            ->get('/central/expediente')
            ->assertOk()
            ->assertSee('Cooperativa: Cooperativa Páginas · Solo consulta')
            ->assertSee('Expediente de Colaborador');

        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertNull(app(TenantManager::class)->context());
    }
}
