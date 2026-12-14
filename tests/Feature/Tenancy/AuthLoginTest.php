<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Auth\Login;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class AuthLoginTest extends TestCase
{
    use InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
    }

    private function linkEmployee(User $user, array $overrides = []): Employee
    {
        return Employee::create(array_merge([
            'numero_empleado' => 'EMP-'.bin2hex(random_bytes(3)),
            'nombre' => 'Colaborador',
            'apellido_paterno' => 'Prueba',
            'activo' => true,
            'central_user_id' => $user->getKey(),
        ], $overrides));
    }

    public function test_api_login_accepts_username(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'jperez',
            'email' => 'jperez@test.test',
            'password' => 'password',
        ]);
        $this->linkEmployee($user);

        $response = $this->postJson('/api/v1/auth/login', [
            'login' => 'jperez',
            'password' => 'password',
            'device' => ['uuid' => 'device-username', 'marca' => 'Xiaomi', 'modelo' => 'Redmi'],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['token', 'user' => ['employee', 'work_center']]);

        $this->assertSame(1, DB::connection('central')->table('personal_access_tokens')->count());
    }

    public function test_api_login_accepts_literal_username_field(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'literal_username',
            'email' => 'literal_username@test.test',
            'password' => 'password',
        ]);
        $this->linkEmployee($user);

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'literal_username',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.username', 'literal_username')
            ->assertJsonStructure(['token', 'user' => ['employee', 'work_center']]);

        $this->assertSame(1, DB::connection('central')->table('personal_access_tokens')->count());
    }

    public function test_api_login_rejects_invalid_credentials_for_literal_username_field(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'literal_bad',
            'email' => 'literal_bad@test.test',
            'password' => 'correct-password',
        ]);
        $this->linkEmployee($user);

        $this->postJson('/api/v1/auth/login', [
            'username' => 'literal_bad',
            'password' => 'wrong-password',
        ])->assertStatus(422);

        $this->assertSame(0, DB::connection('central')->table('personal_access_tokens')->count());
    }

    public function test_api_login_accepts_email(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'consulta', [
            'username' => 'correo.user',
            'email' => 'correo@test.test',
            'password' => 'password',
        ]);
        $this->linkEmployee($user);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'correo@test.test',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('success', true);
    }

    public function test_api_login_rejects_invalid_credentials(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'badpass',
            'email' => 'badpass@test.test',
            'password' => 'correct-password',
        ]);
        $this->linkEmployee($user);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'badpass',
            'password' => 'wrong-password',
        ])->assertStatus(422);
    }

    public function test_api_login_rejects_inactive_user(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'inactive',
            'email' => 'inactive@test.test',
            'password' => 'password',
            'is_active' => false,
        ]);
        $this->linkEmployee($user);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'inactive',
            'password' => 'password',
        ])->assertStatus(422);
    }

    public function test_api_login_rejects_super_admin(): void
    {
        $superAdmin = User::create([
            'name' => 'Super Admin',
            'username' => 'root',
            'email' => 'root@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $superAdmin->assignRole('super_admin');

        $this->postJson('/api/v1/auth/login', [
            'login' => 'root',
            'password' => 'password',
        ])->assertStatus(422);

        $this->assertSame(0, DB::connection('central')->table('personal_access_tokens')->count());
    }

    public function test_api_login_rejects_user_without_active_membership(): void
    {
        $user = User::create([
            'name' => 'Sin membresía',
            'username' => 'nomember',
            'email' => 'nomember@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->linkEmployee($user);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'nomember',
            'password' => 'password',
        ])->assertStatus(422);
    }

    public function test_api_login_rejects_inactive_membership(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'inactive_member',
            'email' => 'inactive_member@test.test',
        ]);
        Membership::where('user_id', $user->getKey())->update(['active' => false]);
        $this->linkEmployee($user);

        $this->postJson('/api/v1/auth/login', [
            'login' => 'inactive_member',
            'password' => 'password',
        ])->assertStatus(422);
    }

    public function test_api_login_rejects_user_without_colaborador_when_tenant_has_employees(): void
    {
        $other = $this->createCoopUser($this->defaultCompany, 'admin', ['username' => 'other']);
        $this->linkEmployee($other);

        $user = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'unlinked',
            'email' => 'unlinked@test.test',
        ]);
        // No linked employee; tenant already has one employee.
        $this->assertNull(Employee::query()->where('central_user_id', $user->getKey())->first());

        $this->postJson('/api/v1/auth/login', [
            'login' => 'unlinked',
            'password' => 'password',
        ])->assertStatus(422);
    }

    public function test_api_login_allows_bootstrap_admin_while_tenant_has_no_employees(): void
    {
        $company = $this->createTenantCompany('bootstrap-coop', 'Bootstrap Coop');
        $admin = $this->createCoopUser($company, 'admin', [
            'username' => 'bootstrap_admin',
            'email' => 'bootstrap_admin@test.test',
            'password' => 'password',
        ]);

        $this->assertSame(0, Employee::on('tenant')->count());

        $this->postJson('/api/v1/auth/login', [
            'login' => 'bootstrap_admin',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('success', true);
    }

    public function test_web_filament_login_accepts_username(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $user = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'webuser',
            'email' => 'webuser@test.test',
            'password' => 'password',
        ]);
        $this->linkEmployee($user);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'webuser',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_web_filament_login_accepts_email(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $user = $this->createCoopUser($this->defaultCompany, 'revisor', [
            'username' => 'webemailuser',
            'email' => 'webemail@test.test',
            'password' => 'password',
        ]);
        $this->linkEmployee($user);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'webemail@test.test',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_web_filament_login_rejects_invalid_credentials(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $user = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'webbad',
            'email' => 'webbad@test.test',
            'password' => 'password',
        ]);
        $this->linkEmployee($user);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'webbad',
                'password' => 'wrong',
            ])
            ->call('authenticate');

        Auth::logout();
        $this->assertGuest();
    }

    public function test_web_filament_login_rejects_super_admin_on_admin_panel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $superAdmin = User::create([
            'name' => 'Super Admin',
            'username' => 'super_web',
            'email' => 'super_web@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $superAdmin->assignRole('super_admin');

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'super_web',
                'password' => 'password',
            ])
            ->call('authenticate');

        $this->assertGuest();
    }
}
