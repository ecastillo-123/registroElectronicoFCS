<?php

namespace Tests\Feature\Tenancy;

use App\Models\CheckIn;
use App\Models\Company;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\User;
use App\Models\WorkCenter;
use App\Tenancy\TenantManager;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class TenancyIsolationTest extends TestCase
{
    use InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
    }

    /**
     * @return array{company: Company, user: User, employee: Employee, center: WorkCenter}
     */
    private function seedCooperative(string $slug, string $numeroEmpleado, string $username): array
    {
        $company = $slug === 'default-coop'
            ? $this->defaultCompany
            : $this->createTenantCompany($slug, ucfirst($slug));

        $previous = app(TenantManager::class)->connectedCompany();
        app(TenantManager::class)->connect($company);

        try {
            $center = WorkCenter::create([
                'nombre' => 'Centro '.$slug,
                'lat' => 20.1,
                'lng' => -103.1,
                'radio_metros' => 100,
                'activo' => true,
            ]);

            $user = $this->createCoopUser($company, 'admin', [
                'username' => $username,
                'email' => $username.'@test.test',
                'password' => 'password',
            ]);

            $employee = Employee::create([
                'numero_empleado' => $numeroEmpleado,
                'nombre' => 'Emp '.$slug,
                'apellido_paterno' => 'Test',
                'work_center_id' => $center->id,
                'activo' => true,
                'central_user_id' => $user->getKey(),
            ]);

            Device::create([
                'uuid' => 'device-'.$slug,
                'marca' => 'Marca '.$slug,
                'modelo' => 'Modelo '.$slug,
                'user_id' => $user->getKey(),
                'activo' => true,
            ]);

            CheckIn::create([
                'employee_id' => $employee->id,
                'user_id' => $user->getKey(),
                'work_center_id' => $center->id,
                'tipo' => 'entrada',
                'lat' => 20.1,
                'lng' => -103.1,
                'dentro_rango' => true,
                'fecha_dispositivo' => now(),
            ]);
        } finally {
            if ($previous) {
                app(TenantManager::class)->connect($previous);
            }
        }

        return compact('company', 'user', 'employee', 'center');
    }

    private function loginToken(string $username): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'login' => $username,
            'password' => 'password',
        ])->assertOk()->json('token');
    }

    public function test_request_is_served_from_users_own_tenant(): void
    {
        $a = $this->seedCooperative('coop-a', 'A-001', 'usera');
        $this->seedCooperative('coop-b', 'B-001', 'userb');

        $token = $this->loginToken('usera');

        $this->withToken($token)
            ->getJson('/api/v1/estado')
            ->assertOk()
            ->assertJsonPath('user.employee.numero_empleado', 'A-001')
            ->assertJsonPath('user.work_center.nombre', 'Centro coop-a')
            ->assertJsonPath('user.devices.0.modelo', 'Modelo coop-a')
            ->assertJsonPath('ultima_checada.work_center', 'Centro coop-a');
    }

    public function test_client_supplied_tenant_identifier_is_ignored(): void
    {
        $a = $this->seedCooperative('coop-a', 'A-001', 'usera');
        $b = $this->seedCooperative('coop-b', 'B-001', 'userb');

        $token = $this->loginToken('usera');

        $response = $this->withToken($token)
            ->withHeaders(['X-Tenant' => 'coop-b', 'X-Tenant-Id' => (string) $b['company']->id])
            ->getJson('/api/v1/estado?tenant=coop-b&company_id='.$b['company']->id.'&db_name=tenant_coop_b');

        $response->assertOk()
            ->assertJsonPath('user.employee.numero_empleado', 'A-001')
            ->assertJsonPath('user.work_center.nombre', 'Centro coop-a');

        $this->assertStringNotContainsString('B-001', $response->getContent());
        $this->assertStringNotContainsString('Centro coop-b', $response->getContent());
    }

    public function test_sequential_requests_purge_connection_between_tenants(): void
    {
        $a = $this->seedCooperative('coop-a', 'A-001', 'usera');
        $b = $this->seedCooperative('coop-b', 'B-001', 'userb');

        $tokenA = $this->loginToken('usera');
        $tokenB = $this->loginToken('userb');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenA)->getJson('/api/v1/estado')
            ->assertOk()
            ->assertJsonPath('user.employee.numero_empleado', 'A-001');
        $this->assertSame('central', DB::getDefaultConnection());

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)->getJson('/api/v1/estado')
            ->assertOk()
            ->assertJsonPath('user.employee.numero_empleado', 'B-001');
        $this->assertSame('central', DB::getDefaultConnection());

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenA)->getJson('/api/v1/estado')
            ->assertOk()
            ->assertJsonPath('user.employee.numero_empleado', 'A-001');
        $this->assertSame('central', DB::getDefaultConnection());
    }

    public function test_missing_or_inactive_membership_is_denied(): void
    {
        $a = $this->seedCooperative('coop-a', 'A-001', 'usera');

        $token = $this->loginToken('usera');

        Membership::where('user_id', $a['user']->getKey())->update(['active' => false]);

        $this->withToken($token)
            ->getJson('/api/v1/estado')
            ->assertStatus(403);
    }

    public function test_admin_panel_denies_inactive_user_and_inactive_membership(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $seeded = $this->seedCooperative('default-coop', 'GUARD-001', 'guard_admin');

        $this->actingAs($seeded['user'])
            ->get('/admin/work-centers')
            ->assertOk();

        $seeded['user']->forceFill(['is_active' => false])->save();

        $this->actingAs($seeded['user']->fresh())
            ->get('/admin/work-centers')
            ->assertForbidden();

        $seeded['user']->forceFill(['is_active' => true])->save();
        Membership::where('user_id', $seeded['user']->getKey())->update(['active' => false]);

        $this->actingAs($seeded['user']->fresh())
            ->get('/admin/work-centers')
            ->assertForbidden();
    }

    public function test_super_admin_token_cannot_open_tenant_context(): void
    {
        $this->seedCooperative('coop-a', 'A-001', 'usera');

        $superAdmin = User::create([
            'name' => 'Super',
            'username' => 'super_api',
            'email' => 'super_api@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $superAdmin->assignRole('super_admin');

        $token = $superAdmin->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/estado')
            ->assertStatus(403);
    }
}
