<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Central\Pages\ChangePassword as CentralChangePassword;
use App\Filament\Pages\ChangePassword;
use App\Models\Employee;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
    }

    private function flaggedUser(array $overrides = []): User
    {
        $user = $this->createCoopUser($this->defaultCompany, 'admin', array_merge([
            'username' => 'tempuser',
            'email' => 'tempuser@test.test',
            'password' => 'temporary123',
            'must_change_password' => true,
        ], $overrides));

        Employee::create([
            'numero_empleado' => 'EMP-'.bin2hex(random_bytes(3)),
            'nombre' => 'Temporal',
            'apellido_paterno' => 'User',
            'activo' => true,
            'central_user_id' => $user->getKey(),
        ]);

        return $user;
    }

    private function flaggedSuperAdmin(): User
    {
        $user = User::create([
            'name' => 'Super Admin',
            'username' => 'flagged_super_'.bin2hex(random_bytes(3)),
            'email' => 'flagged_super_'.bin2hex(random_bytes(3)).'@test.test',
            'password' => 'temporary123',
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_api_blocks_endpoints_until_password_changes(): void
    {
        $this->flaggedUser();

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => 'tempuser',
            'password' => 'temporary123',
        ])->assertOk();

        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/estado')
            ->assertStatus(403)
            ->assertJsonPath('error', 'password_change_required');

        $this->withToken($token)
            ->postJson('/api/v1/checar', [
                'tipo' => 'entrada',
                'lat' => 20.1,
                'lng' => -103.1,
            ])
            ->assertStatus(403)
            ->assertJsonPath('error', 'password_change_required');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();
    }

    public function test_api_change_password_clears_flag_and_revokes_tokens(): void
    {
        $user = $this->flaggedUser();

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => 'tempuser',
            'password' => 'temporary123',
        ])->assertOk();
        $oldToken = $login->json('token');

        $this->withToken($oldToken)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'wrong',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertStatus(422);

        $this->withToken($oldToken)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'temporary123',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('new-password-123', $user->password));

        $this->assertSame(0, DB::connection('central')->table('personal_access_tokens')->count());
        $this->app['auth']->forgetGuards();

        $this->withToken($oldToken)
            ->getJson('/api/v1/estado')
            ->assertStatus(401);

        $newToken = $this->postJson('/api/v1/auth/login', [
            'login' => 'tempuser',
            'password' => 'new-password-123',
        ])->assertOk()->json('token');

        $this->withToken($newToken)
            ->getJson('/api/v1/estado')
            ->assertOk();
    }

    public function test_web_redirects_flagged_user_to_change_password_page(): void
    {
        $user = $this->flaggedUser();
        $this->actingAs($user);

        $this->get('/admin')->assertRedirect(url('/admin/change-password'));
        $this->get('/admin/work-centers')->assertRedirect(url('/admin/change-password'));

        $this->get('/admin/change-password')
            ->assertOk()
            ->assertSee('Cambiar contraseña');
    }

    public function test_web_change_password_clears_flag_and_restores_access(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = $this->flaggedUser();
        $this->actingAs($user);

        Livewire::test(ChangePassword::class)
            ->set('current_password', 'wrong')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('changePassword')
            ->assertHasErrors('current_password');

        Livewire::test(ChangePassword::class)
            ->set('current_password', 'temporary123')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('changePassword')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('new-password-123', $user->password));

        $this->actingAs($user->fresh())
            ->get('/admin')
            ->assertOk();
    }

    public function test_web_redirects_flagged_super_admin_to_central_change_password_page(): void
    {
        $user = $this->flaggedSuperAdmin();
        $this->actingAs($user);

        $this->get('/central')->assertRedirect(url('/central/change-password'));

        $this->get('/central/change-password')
            ->assertOk()
            ->assertSee('Cambiar contraseña');
    }

    public function test_web_central_change_password_clears_flag_and_restores_access(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $user = $this->flaggedSuperAdmin();
        $this->actingAs($user);

        Livewire::test(CentralChangePassword::class)
            ->set('current_password', 'wrong')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('changePassword')
            ->assertHasErrors('current_password');

        Livewire::test(CentralChangePassword::class)
            ->set('current_password', 'temporary123')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('changePassword')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('new-password-123', $user->password));

        $this->actingAs($user->fresh())
            ->get('/central')
            ->assertOk();
    }
}
