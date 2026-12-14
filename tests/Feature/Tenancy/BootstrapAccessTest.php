<?php

namespace Tests\Feature\Tenancy;

use App\Models\Employee;
use App\Models\Membership;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class BootstrapAccessTest extends TestCase
{
    use InteractsWithTenancy;

    private function bootstrapAdmin(string $slug): array
    {
        $company = $this->createTenantCompany($slug, ucfirst($slug));
        $admin = $this->createCoopUser($company, 'admin', [
            'username' => $slug.'_admin',
            'email' => $slug.'_admin@test.test',
            'password' => 'password',
        ]);

        Membership::query()
            ->where('user_id', $admin->getKey())
            ->update(['bootstrap_exception' => true]);

        return [$company, $admin];
    }

    private function createTenantEmployee(string $numeroEmpleado, ?int $centralUserId = null): Employee
    {
        return Employee::create([
            'numero_empleado' => $numeroEmpleado,
            'nombre' => 'Colaborador',
            'apellido_paterno' => 'Tenant',
            'activo' => true,
            'central_user_id' => $centralUserId,
        ]);
    }

    public function test_empty_tenant_bootstrap_admin_can_access_web_panel_without_colaborador(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        [$company, $admin] = $this->bootstrapAdmin('empty-web');
        $this->connectTenant($company);
        $this->assertSame(0, Employee::query()->count());

        $this->actingAs($admin)
            ->get('/admin/work-centers')
            ->assertOk();
    }

    public function test_bootstrap_admin_is_denied_once_first_colaborador_exists_and_allowed_after_link(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        [$company, $admin] = $this->bootstrapAdmin('linked-web');
        $this->connectTenant($company);
        $employee = $this->createTenantEmployee('BOOT-001');

        $this->actingAs($admin)
            ->get('/admin/work-centers')
            ->assertForbidden();

        $this->connectTenant($company);
        $employee->forceFill(['central_user_id' => $admin->getKey()])->save();

        $this->actingAs($admin)
            ->get('/admin/work-centers')
            ->assertOk();
    }

    public function test_api_login_rejects_unlinked_bootstrap_admin_once_first_colaborador_exists(): void
    {
        [$company, $admin] = $this->bootstrapAdmin('linked-api');
        $this->connectTenant($company);
        $this->createTenantEmployee('BOOT-API-1');

        $this->postJson('/api/v1/auth/login', [
            'username' => $admin->username,
            'password' => 'password',
        ])->assertStatus(422);

        $this->assertSame(0, DB::connection('central')->table('personal_access_tokens')->count());

        $this->createTenantEmployee('BOOT-API-2', $admin->getKey());

        $this->postJson('/api/v1/auth/login', [
            'username' => $admin->username,
            'password' => 'password',
        ])->assertOk()->assertJsonPath('success', true);
    }
}
