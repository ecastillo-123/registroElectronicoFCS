<?php

namespace Tests\Feature;

use App\Filament\Resources\CheckIns\CheckInResource;
use App\Filament\Resources\CheckIns\Pages\ListCheckIns;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\WorkCenterResource\Pages\CreateWorkCenter;
use App\Models\CheckIn;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkCenter;
use App\Services\CheckInExporter;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use InteractsWithTenancy;

    private function crearAdmin(): User
    {
        $permisos = [
            'ver_checadas',
            'validar_checadas',
            'gestionar_centros',
            'gestionar_empresas',
            'gestionar_empleados',
            'gestionar_usuarios',
            'gestionar_roles',
        ];
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p]);
        }
        $admin = Role::firstOrCreate(['name' => 'admin']);
        $admin->syncPermissions($permisos);

        $user = User::create([
            'name' => 'Admin',
            'username' => 'admin_'.bin2hex(random_bytes(3)),
            'email' => 'admin_'.bin2hex(random_bytes(3)).'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('admin');
        $this->createMembership($user, $this->defaultCompany, 'admin');

        return $user;
    }

    private function datosDemo(User $admin): array
    {
        $centro = WorkCenter::create([
            'nombre' => 'Planta',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'radio_metros' => 150,
            'activo' => true,
        ]);
        $empleado = Employee::create([
            'numero_empleado' => 'EMP-1',
            'nombre' => 'Juan',
            'apellido_paterno' => 'Pérez',
            'work_center_id' => $centro->id,
            'activo' => true,
        ]);
        $empleado->update(['central_user_id' => $admin->getKey()]);

        return [$centro, $empleado];
    }

    public function test_login_page_carga(): void
    {
        $this->get('/admin/login')->assertStatus(200);
    }

    public function test_paginas_admin_cargan_para_admin(): void
    {
        $admin = $this->crearAdmin();
        $this->datosDemo($admin);

        $this->actingAs($admin);

        $this->get('/admin')->assertOk();
        $this->get('/admin/work-centers')->assertOk();
        $this->get('/admin/work-centers/create')->assertOk();
        $this->get('/admin/employees')->assertOk();
        $this->get('/admin/users')->assertOk();
        $this->get('/admin/roles')->assertOk();
        $this->get('/admin/check-ins')->assertOk();
    }

    public function test_usuario_sin_permisos_no_ve_recursos(): void
    {
        $admin = $this->crearAdmin();
        $this->datosDemo($admin);

        $user = User::create([
            'name' => 'Revisor',
            'username' => 'revisor_'.bin2hex(random_bytes(3)),
            'email' => 'revisor_'.bin2hex(random_bytes(3)).'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->createMembership($user, $this->defaultCompany, 'consulta');
        Employee::create([
            'numero_empleado' => 'EMP-NOPERM-'.bin2hex(random_bytes(3)),
            'nombre' => 'Sin',
            'apellido_paterno' => 'Permisos',
            'activo' => true,
            'central_user_id' => $user->getKey(),
        ]);

        $this->actingAs($user);

        $this->get('/admin/work-centers')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_aprobacion_de_checada(): void
    {
        $admin = $this->crearAdmin();
        [, $empleado] = $this->datosDemo($admin);

        $checada = CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $admin->id,
            'work_center_id' => 1,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => false,
            'distancia_metros' => 500,
        ]);

        $this->assertNull($checada->validado);

        $checada->update([
            'validado' => true,
            'validado_por' => $admin->id,
            'validado_at' => now(),
        ]);

        $this->assertTrue($checada->fresh()->validado);
    }

    public function test_crear_centro_normaliza_coordenadas_sin_punto_decimal(): void
    {
        $admin = $this->crearAdmin();
        $this->actingAs($admin);

        Livewire::test(CreateWorkCenter::class)
            ->fillForm([
                'nombre' => 'Casa',
                'direccion' => 'Santa Elena #226, Jiutepec',
                'radio_metros' => 100,
                'activo' => true,
                'lat' => '18.9224536',
                'lng' => '-991815521',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('work_centers', [
            'nombre' => 'Casa',
            'lat' => 18.9224536,
            'lng' => -99.1815521,
        ], 'tenant');
    }

    public function test_crear_usuario_toma_correo_del_empleado(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = $this->crearAdmin();
        [, $empleado] = $this->datosDemo($admin);

        $nuevoEmpleado = Employee::create([
            'numero_empleado' => 'EMP-USER',
            'nombre' => 'Juan',
            'apellido_paterno' => 'Pérez',
            'email' => 'juan.perez@checador.test',
            'work_center_id' => $empleado->work_center_id,
            'activo' => true,
        ]);

        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Juan Pérez',
                'username' => 'juan.perez',
                'email' => '',
                'role' => 'consulta',
                'employee_id' => $nuevoEmpleado->id,
                'password' => 'secret123',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'username' => 'juan.perez',
            'email' => 'juan.perez@checador.test',
            'must_change_password' => 1,
        ], 'central');
        $this->assertSame(
            User::query()->where('username', 'juan.perez')->value('id'),
            $nuevoEmpleado->fresh()->central_user_id,
        );
    }

    public function test_tabla_checadas_muestra_texto_compacto(): void
    {
        $admin = $this->crearAdmin();
        [, $empleado] = $this->datosDemo($admin);

        CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $admin->id,
            'work_center_id' => 1,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'distancia_metros' => 12.5,
        ]);

        $this->actingAs($admin);

        $this->get('/admin/check-ins')
            ->assertOk()
            ->assertSee('text-xs');
    }

    public function test_modal_checada_muestra_mapa(): void
    {
        $admin = $this->crearAdmin();
        [, $empleado] = $this->datosDemo($admin);

        $checada = CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $admin->id,
            'work_center_id' => 1,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'distancia_metros' => 12.5,
        ]);

        $html = view('filament.components.checkin-map', ['record' => $checada])->render();

        $this->assertStringContainsString('checkin-map-'.$checada->id, $html);
        $this->assertStringContainsString('data-lat="20.659698', $html);
        $this->assertStringContainsString('data-lng="-103.349609', $html);
    }

    public function test_empleado_se_puede_crear_con_datos_de_trabajador(): void
    {
        $admin = $this->crearAdmin();
        $this->actingAs($admin);

        $device = Device::create([
            'uuid' => 'android-abc123',
            'marca' => 'Samsung',
            'modelo' => 'Galaxy A54',
            'activo' => true,
        ]);

        $horario = [
            'lunes' => [
                'labora' => true,
                'modalidad' => 'continua',
                'entrada' => '09:00',
                'salida' => '18:00',
                'interrupcion_inicio' => '14:00',
                'interrupcion_fin' => '15:00',
                'puede_salir' => true,
                'reposo_minutos' => 60,
            ],
        ];

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'numero_empleado' => 'EMP-10',
                'nombre' => 'Carlos',
                'apellido_paterno' => 'Mendoza',
                'apellido_materno' => 'López',
                'rfc' => 'MELC850101ABC',
                'curp' => 'MELC850101HDFNPR09',
                'sexo' => 'hombre',
                'telefono' => '7771234567',
                'email' => 'carlos@test.test',
                'area' => 'Línea 1',
                'departamento' => 'Producción',
                'puesto' => 'Operador de producción',
                'fecha_ingreso' => '2026-01-15',
                'salario_diario' => '350.50',
                'zona_salarial' => 'salario_minimo_general',
                'edad_condicion' => 'mayor_18',
                'jornada_pactada' => '2027_46',
                'horario_pactado' => $horario,
                'fecha_permiso_paternidad' => '2026-02-01',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $employee = Employee::query()->where('numero_empleado', 'EMP-10')->firstOrFail();

        $this->assertSame('MELC850101ABC', $employee->rfc);
        $this->assertSame('MELC850101HDFNPR09', $employee->curp);
        $this->assertSame('hombre', $employee->sexo);
        $this->assertSame('Línea 1', $employee->area);
        $this->assertSame('Operador de producción', $employee->puesto);
        $this->assertSame('2027_46', $employee->jornada_pactada);
        $this->assertSame(480, $employee->horario_pactado['lunes']['efectivas_minutos']);
        $this->assertSame('2026-02-01', $employee->fecha_permiso_paternidad?->format('Y-m-d'));
        $this->assertNull($employee->fecha_probable_parto);
    }

    public function test_consulta_solo_ve_sus_checadas(): void
    {
        $admin = $this->crearAdmin();
        Role::firstOrCreate(['name' => 'consulta']);

        $centroA = WorkCenter::create([
            'nombre' => 'Centro A',
            'lat' => 20.1,
            'lng' => -103.1,
            'radio_metros' => 100,
            'activo' => true,
        ]);
        $centroB = WorkCenter::create([
            'nombre' => 'Centro B',
            'lat' => 20.2,
            'lng' => -103.2,
            'radio_metros' => 100,
            'activo' => true,
        ]);

        $empleadoA = Employee::create([
            'numero_empleado' => 'EMP-A',
            'nombre' => 'Ana',
            'apellido_paterno' => 'Reyes',
            'work_center_id' => $centroA->id,
            'activo' => true,
        ]);
        $empleadoB = Employee::create([
            'numero_empleado' => 'EMP-B',
            'nombre' => 'Beto',
            'apellido_paterno' => 'Sosa',
            'work_center_id' => $centroB->id,
            'activo' => true,
        ]);

        $consulta = User::create([
            'name' => 'Consulta',
            'username' => 'consulta_panel',
            'email' => 'consulta@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $consulta->assignRole('consulta');
        $this->createMembership($consulta, $this->defaultCompany, 'consulta');
        $empleadoA->update(['central_user_id' => $consulta->getKey()]);

        $checadaPropia = CheckIn::create([
            'employee_id' => $empleadoA->id,
            'user_id' => $consulta->id,
            'work_center_id' => $centroA->id,
            'tipo' => 'entrada',
            'lat' => 20.1,
            'lng' => -103.1,
            'dentro_rango' => true,
        ]);
        $checadaAjena = CheckIn::create([
            'employee_id' => $empleadoB->id,
            'user_id' => $admin->id,
            'work_center_id' => $centroB->id,
            'tipo' => 'entrada',
            'lat' => 20.2,
            'lng' => -103.2,
            'dentro_rango' => true,
        ]);

        $this->actingAs($consulta);

        $ids = CheckInResource::getEloquentQuery()->pluck('id');

        $this->assertTrue($ids->contains($checadaPropia->id));
        $this->assertFalse($ids->contains($checadaAjena->id));
    }

    public function test_revisor_solo_ve_checadas_de_su_centro(): void
    {
        $this->crearAdmin();
        Role::firstOrCreate(['name' => 'revisor']);

        $centroA = WorkCenter::create([
            'nombre' => 'Centro A',
            'lat' => 20.1,
            'lng' => -103.1,
            'radio_metros' => 100,
            'activo' => true,
        ]);
        $centroB = WorkCenter::create([
            'nombre' => 'Centro B',
            'lat' => 20.2,
            'lng' => -103.2,
            'radio_metros' => 100,
            'activo' => true,
        ]);

        $empleadoA = Employee::create([
            'numero_empleado' => 'EMP-A',
            'nombre' => 'Ana',
            'apellido_paterno' => 'Reyes',
            'work_center_id' => $centroA->id,
            'activo' => true,
        ]);
        $empleadoB = Employee::create([
            'numero_empleado' => 'EMP-B',
            'nombre' => 'Beto',
            'apellido_paterno' => 'Sosa',
            'work_center_id' => $centroB->id,
            'activo' => true,
        ]);

        $revisor = User::create([
            'name' => 'Revisor',
            'username' => 'revisor_panel',
            'email' => 'revisor_panel@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $revisor->assignRole('revisor');
        $this->createMembership($revisor, $this->defaultCompany, 'revisor');
        $empleadoA->update(['central_user_id' => $revisor->getKey()]);

        $checadaCentroA = CheckIn::create([
            'employee_id' => $empleadoA->id,
            'user_id' => $revisor->id,
            'work_center_id' => $centroA->id,
            'tipo' => 'entrada',
            'lat' => 20.1,
            'lng' => -103.1,
            'dentro_rango' => true,
        ]);
        $checadaCentroB = CheckIn::create([
            'employee_id' => $empleadoB->id,
            'user_id' => $revisor->id,
            'work_center_id' => $centroB->id,
            'tipo' => 'entrada',
            'lat' => 20.2,
            'lng' => -103.2,
            'dentro_rango' => true,
        ]);

        $this->actingAs($revisor);

        $ids = CheckInResource::getEloquentQuery()->pluck('id');

        $this->assertTrue($ids->contains($checadaCentroA->id));
        $this->assertFalse($ids->contains($checadaCentroB->id));
    }

    public function test_filtros_checadas_por_rango_numero_y_nombre(): void
    {
        $admin = $this->crearAdmin();
        [$centro, $empleado] = $this->datosDemo($admin);

        $empleado2 = Employee::create([
            'numero_empleado' => 'EMP-2',
            'nombre' => 'María',
            'apellido_paterno' => 'López',
            'work_center_id' => $centro->id,
            'activo' => true,
        ]);

        CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $admin->id,
            'work_center_id' => $centro->id,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'created_at' => now()->subDays(2),
        ]);
        CheckIn::create([
            'employee_id' => $empleado2->id,
            'user_id' => $admin->id,
            'work_center_id' => $centro->id,
            'tipo' => 'salida',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => false,
            'created_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(ListCheckIns::class)
            ->filterTable('numero_empleado', ['value' => 'EMP-1'])
            ->assertCanSeeTableRecords(
                CheckIn::where('employee_id', $empleado->id)->get(),
            );

        Livewire::test(ListCheckIns::class)
            ->filterTable('nombre_empleado', ['value' => 'María'])
            ->assertCanSeeTableRecords(
                CheckIn::where('employee_id', $empleado2->id)->get(),
            );

        Livewire::test(ListCheckIns::class)
            ->filterTable('rango_fechas', [
                'desde' => now()->toDateString(),
                'hasta' => now()->toDateString(),
            ])
            ->assertCanSeeTableRecords(
                CheckIn::whereDate('created_at', today())->get(),
            );
    }

    public function test_exportar_checadas_excel_y_pdf(): void
    {
        $admin = $this->crearAdmin();
        [, $empleado] = $this->datosDemo($admin);

        CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $admin->id,
            'work_center_id' => 1,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'distancia_metros' => 12.5,
        ]);

        $this->actingAs($admin);

        Livewire::test(ListCheckIns::class)
            ->assertActionVisible('exportar_excel')
            ->assertActionVisible('exportar_pdf');

        $records = CheckIn::with(['employee', 'device', 'workCenter'])->get();

        $excel = CheckInExporter::excel($records, []);
        $this->assertEquals(200, $excel->getStatusCode());
        $this->assertStringContainsString('registros_', (string) $excel->headers->get('content-disposition'));

        $pdf = CheckInExporter::pdf($records, [
            'rango_fechas' => ['desde' => null, 'hasta' => null],
        ]);
        $this->assertInstanceOf(StreamedResponse::class, $pdf);
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $pdf->headers->get('content-disposition'));
        $this->assertStringContainsString('registros_', (string) $pdf->headers->get('content-disposition'));

        ob_start();
        $pdf->sendContent();
        $contenido = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $contenido);
    }
}
