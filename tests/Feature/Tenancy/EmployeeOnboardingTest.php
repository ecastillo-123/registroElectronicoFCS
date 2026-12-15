<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Resources\Employees\Pages\CreateEmployee;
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
}
