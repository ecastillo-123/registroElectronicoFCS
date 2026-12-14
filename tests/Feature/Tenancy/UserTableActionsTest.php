<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\User;
use App\Models\WorkCenter;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class UserTableActionsTest extends TestCase
{
    use InteractsWithTenancy;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
        $this->admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'user_actions_admin',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
    }

    /**
     * @return array{0: User, 1: Employee, 2: string}
     */
    private function createLinkedTarget(string $username): array
    {
        $center = WorkCenter::create([
            'nombre' => 'Centro '.$username,
            'lat' => 20.1,
            'lng' => -103.1,
            'radio_metros' => 100,
            'activo' => true,
        ]);

        $user = $this->createCoopUser($this->defaultCompany, 'revisor', [
            'username' => $username,
            'email' => $username.'@test.test',
            'password' => 'password',
        ]);

        $employee = Employee::create([
            'numero_empleado' => 'EMP-'.strtoupper($username),
            'nombre' => 'Colaborador',
            'apellido_paterno' => ucfirst($username),
            'work_center_id' => $center->id,
            'activo' => true,
            'central_user_id' => $user->getKey(),
        ]);

        $token = $user->createToken('user-actions-'.$username)->plainTextToken;

        return [$user, $employee, $token];
    }

    public function test_bulk_delete_is_replaced_with_safe_deactivation(): void
    {
        [$userOne, $employeeOne] = $this->createLinkedTarget('bulk_one');
        [$userTwo, $employeeTwo] = $this->createLinkedTarget('bulk_two');

        Livewire::test(ListUsers::class)
            ->assertTableBulkActionDoesNotExist('delete')
            ->assertTableBulkActionExists('deactivate')
            ->callTableBulkAction('deactivate', [$userOne, $userTwo]);

        foreach ([[$userOne, $employeeOne], [$userTwo, $employeeTwo]] as [$user, $employee]) {
            $fresh = $user->fresh();

            $this->assertNotNull($fresh);
            $this->assertFalse((bool) $fresh->is_active);
            $this->assertFalse((bool) Membership::query()
                ->where('user_id', $user->getKey())
                ->where('company_id', $this->defaultCompany->getKey())
                ->value('active'));
            $this->assertSame(0, $fresh->tokens()->count());
            $this->assertSame($user->getKey(), $employee->fresh()->central_user_id);
        }
    }

    public function test_toggle_column_uses_membership_state_and_revokes_tokens(): void
    {
        [$user, $employee] = $this->createLinkedTarget('toggle_user');
        $this->assertSame(1, $user->tokens()->count());

        Livewire::test(ListUsers::class)
            ->call('updateTableColumnState', 'is_active', (string) $user->getKey(), false);

        $fresh = $user->fresh();
        $this->assertFalse((bool) $fresh->is_active);
        $this->assertFalse((bool) Membership::query()
            ->where('user_id', $user->getKey())
            ->where('company_id', $this->defaultCompany->getKey())
            ->value('active'));
        $this->assertSame(0, $fresh->tokens()->count());
        $this->assertSame($user->getKey(), $employee->fresh()->central_user_id);

        Livewire::test(ListUsers::class)
            ->call('updateTableColumnState', 'is_active', (string) $user->getKey(), true);

        $fresh = $user->fresh();
        $this->assertTrue((bool) $fresh->is_active);
        $this->assertTrue((bool) Membership::query()
            ->where('user_id', $user->getKey())
            ->where('company_id', $this->defaultCompany->getKey())
            ->value('active'));
    }

    public function test_toggle_failure_rolls_back_and_preserves_current_state(): void
    {
        [$user, $employee] = $this->createLinkedTarget('toggle_fail');

        DB::connection('central')->statement(
            "CREATE TRIGGER fail_membership_deactivate BEFORE UPDATE ON user_company WHEN NEW.active = 0 BEGIN SELECT RAISE(ABORT, 'membership update failed'); END;"
        );

        Livewire::test(ListUsers::class)
            ->call('updateTableColumnState', 'is_active', (string) $user->getKey(), false);

        $fresh = $user->fresh();
        $this->assertTrue((bool) $fresh->is_active);
        $this->assertTrue((bool) Membership::query()
            ->where('user_id', $user->getKey())
            ->where('company_id', $this->defaultCompany->getKey())
            ->value('active'));
        $this->assertSame(1, $fresh->tokens()->count());
        $this->assertSame($user->getKey(), $employee->fresh()->central_user_id);
    }
}
