<?php

namespace Tests\Feature;

use App\Filament\Resources\LeaveRequestResource\Pages\CreateLeaveRequest;
use App\Models\CalendarDay;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkCenter;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class VacacionesAusenciasTest extends TestCase
{
    use InteractsWithTenancy;

    private function crearUsuario(bool $autorizado = true): User
    {
        $permiso = Permission::firstOrCreate(['name' => 'gestionar_incidencias']);
        $rol = Role::firstOrCreate(['name' => 'admin']);
        $rol->givePermissionTo($permiso);

        $user = User::create([
            'name' => 'Admin',
            'username' => 'vacaciones_'.bin2hex(random_bytes(3)),
            'email' => 'admin_'.bin2hex(random_bytes(3)).'@vacaciones.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->createMembership($user, $this->defaultCompany, $autorizado ? 'admin' : 'consulta');

        if ($autorizado) {
            $user->assignRole($rol);
        }

        Employee::create([
            'numero_empleado' => 'EMP-ADM-'.bin2hex(random_bytes(3)),
            'nombre' => 'Admin',
            'apellido_paterno' => 'Vacaciones',
            'activo' => true,
            'central_user_id' => $user->getKey(),
        ]);

        return $user;
    }

    private function crearEmpleado(): Employee
    {
        $centro = WorkCenter::create([
            'nombre' => 'Planta',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'radio_metros' => 150,
            'activo' => true,
        ]);

        return Employee::create([
            'numero_empleado' => 'EMP-100',
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ramírez',
            'work_center_id' => $centro->id,
            'activo' => true,
        ]);
    }

    public function test_listado_carga_para_usuario_autorizado(): void
    {
        $user = $this->crearUsuario();
        $empleado = $this->crearEmpleado();

        LeaveRequest::create([
            'employee_id' => $empleado->id,
            'tipo' => 'vacaciones',
            'fecha_inicio' => '2026-09-01',
            'fecha_fin' => '2026-09-05',
            'estatus' => 'pendiente',
        ]);

        $this->actingAs($user);

        $this->get('/admin/vacaciones-ausencias')
            ->assertOk()
            ->assertSee('Vacaciones y Ausencias')
            ->assertSee('PDF / Imprimir');
    }

    public function test_crear_registro_calcula_dias(): void
    {
        $user = $this->crearUsuario();
        $empleado = $this->crearEmpleado();

        CalendarDay::create([
            'fecha' => '2026-09-03',
            'tipo' => 'festivo',
        ]);

        $this->actingAs($user);

        Livewire::test(CreateLeaveRequest::class)
            ->fillForm([
                'employee_id' => $empleado->id,
                'tipo' => 'vacaciones',
                'fecha_inicio' => '2026-09-01',
                'fecha_fin' => '2026-09-05',
                'estatus' => 'pendiente',
                'nota' => 'Periodo vacacional anual',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $registro = LeaveRequest::query()->firstOrFail();

        $this->assertDatabaseHas('leave_requests', [
            'employee_id' => $empleado->id,
            'dias' => 3,
            'estatus' => 'pendiente',
        ], 'tenant');
        $this->assertSame(3, $registro->dias);
    }

    public function test_dias_respetan_calendario_laboral(): void
    {
        $empleado = $this->crearEmpleado();

        CalendarDay::create([
            'fecha' => '2026-09-05',
            'tipo' => 'laboral',
        ]);

        CalendarDay::create([
            'fecha' => '2026-09-03',
            'tipo' => 'festivo',
        ]);

        $registro = LeaveRequest::create([
            'employee_id' => $empleado->id,
            'tipo' => 'vacaciones',
            'fecha_inicio' => '2026-09-01',
            'fecha_fin' => '2026-09-05',
            'estatus' => 'pendiente',
        ]);

        $this->assertSame(4, $registro->dias);
    }

    public function test_pdf_route_devuelve_pdf(): void
    {
        $user = $this->crearUsuario();
        $empleado = $this->crearEmpleado();

        LeaveRequest::create([
            'employee_id' => $empleado->id,
            'tipo' => 'permiso_con_goce',
            'fecha_inicio' => '2026-09-01',
            'fecha_fin' => '2026-09-02',
            'estatus' => 'autorizado',
        ]);

        $this->actingAs($user);

        $this->get(route('admin.vacaciones-ausencias.pdf', ['employee_id' => $empleado->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_usuario_sin_permiso_no_accede_a_pdf(): void
    {
        $user = $this->crearUsuario(autorizado: false);
        $empleado = $this->crearEmpleado();

        $this->actingAs($user);

        $this->get(route('admin.vacaciones-ausencias.pdf', ['employee_id' => $empleado->id]))
            ->assertForbidden();
    }
}
