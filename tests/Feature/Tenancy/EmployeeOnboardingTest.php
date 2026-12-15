<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Employee;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class EmployeeOnboardingTest extends TestCase
{
    use InteractsWithTenancy;

    public function test_first_employee_created_by_coop_admin_is_linked_to_admin(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $company = $this->createTenantCompany('coop-first-employee', 'Coop First Employee');
        $admin = $this->createCoopUser($company, 'admin', [
            'username' => 'first_employee_admin',
            'email' => 'first_employee_admin@test.test',
        ]);

        $this->connectTenant($company);
        $this->actingAs($admin);

        $this->assertSame(0, Employee::query()->count());

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'numero_empleado' => 'EMP-FIRST',
                'nombre' => 'Luis Enrique',
                'apellido_paterno' => 'Vicente',
                'estado_laboral' => 'activo',
                'activo' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $employee = Employee::query()->where('numero_empleado', 'EMP-FIRST')->firstOrFail();
        $this->assertSame($admin->getKey(), (int) $employee->central_user_id);

        $this->actingAs($admin)
            ->get('/admin/employees')
            ->assertOk();

        $this->connectTenant($company);
        $this->actingAs($admin);

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'numero_empleado' => 'EMP-SECOND',
                'nombre' => 'Segundo',
                'apellido_paterno' => 'Colaborador',
                'estado_laboral' => 'activo',
                'activo' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $second = Employee::query()->where('numero_empleado', 'EMP-SECOND')->firstOrFail();
        $this->assertNull($second->central_user_id);
    }

    public function test_edit_user_form_shows_linked_employee_and_allows_reassigning(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $company = $this->createTenantCompany('coop-user-edit', 'Coop User Edit');
        $admin = $this->createCoopUser($company, 'admin', [
            'username' => 'user_edit_admin',
            'email' => 'user_edit_admin@test.test',
        ]);

        $this->connectTenant($company);

        $linked = Employee::create([
            'numero_empleado' => 'EMP-LINKED',
            'nombre' => 'Luis Enrique',
            'apellido_paterno' => 'Vicente',
            'activo' => true,
            'central_user_id' => $admin->getKey(),
        ]);

        $available = Employee::create([
            'numero_empleado' => 'EMP-AVAILABLE',
            'nombre' => 'Otro',
            'apellido_paterno' => 'Colaborador',
            'activo' => true,
        ]);

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $admin->getKey()])
            ->assertFormSet([
                'role' => 'admin',
                'employee_id' => $linked->getKey(),
            ])
            ->fillForm([
                'employee_id' => $available->getKey(),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($linked->fresh()->central_user_id);
        $this->assertSame($admin->getKey(), (int) $available->fresh()->central_user_id);
    }
}
