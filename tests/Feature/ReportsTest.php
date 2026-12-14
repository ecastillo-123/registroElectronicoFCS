<?php

namespace Tests\Feature;

use App\Models\CheckIn;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkCenter;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use InteractsWithTenancy;

    private function usuario(array $permisos): User
    {
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso]);
        }

        $user = User::create([
            'name' => 'Reportes',
            'username' => 'reportes_'.bin2hex(random_bytes(3)),
            'email' => 'reportes_'.bin2hex(random_bytes(3)).'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        Role::firstOrCreate(['name' => 'revisor']);
        $user->assignRole('revisor');
        $user->givePermissionTo($permisos);
        $this->createMembership($user, $this->defaultCompany, 'revisor');

        return $user;
    }

    private function datos(User $user): Employee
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
            'central_user_id' => $user->getKey(),
        ]);

        CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $user->id,
            'tipo' => CheckIn::TIPO_ENTRADA,
            'lat' => 20.659698,
            'lng' => -103.349609,
            'fecha_dispositivo' => now(),
            'dentro_rango' => true,
        ]);

        return $empleado;
    }

    public function test_pagina_de_reportes_carga_con_permiso(): void
    {
        $user = $this->usuario(['ver_reportes']);
        $this->datos($user);

        $this->actingAs($user)
            ->get('/admin/reportes')
            ->assertOk();
    }

    public function test_grupo_reportes_aparece_debajo_de_catalogos(): void
    {
        $user = $this->usuario([
            'ver_checadas',
            'gestionar_centros',
            'gestionar_empresas',
            'gestionar_empleados',
            'gestionar_usuarios',
            'gestionar_roles',
            'gestionar_jornadas',
            'gestionar_calendario',
            'gestionar_reglas',
            'gestionar_incidencias',
            'gestionar_correcciones',
            'ver_auditoria',
            'ver_reportes',
        ]);
        $this->datos($user);

        $html = $this->actingAs($user)->get('/admin')->getContent();

        $posCatalogos = strpos($html, 'data-group-label="Cat');
        $posReportes = strpos($html, 'data-group-label="Reportes"');

        $this->assertNotFalse($posCatalogos);
        $this->assertNotFalse($posReportes);
        $this->assertGreaterThan($posCatalogos, $posReportes);
    }

    public function test_pagina_de_reportes_requiere_permiso(): void
    {
        $user = $this->usuario(['ver_checadas']);
        $this->datos($user);

        $this->actingAs($user)
            ->get('/admin/reportes')
            ->assertForbidden();
    }

    public function test_exporta_excel_y_pdf_por_periodo(): void
    {
        $user = $this->usuario(['ver_reportes']);
        $empleado = $this->datos($user);

        $this->actingAs($user)
            ->get(route('admin.reportes.generar', [
                'tipo' => 'asistencia',
                'formato' => 'excel',
                'modo' => 'periodo',
                'desde' => now()->toDateString(),
                'hasta' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->actingAs($user)
            ->get(route('admin.reportes.generar', [
                'tipo' => 'asistencia',
                'formato' => 'pdf',
                'modo' => 'periodo',
                'desde' => now()->toDateString(),
                'hasta' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($user)
            ->get(route('admin.reportes.generar', [
                'tipo' => 'trazabilidad',
                'formato' => 'imprimir',
                'modo' => 'fecha',
                'fecha' => now()->toDateString(),
                'employee_id' => $empleado->id,
            ]))
            ->assertOk()
            ->assertSee('Trazabilidad por Trabajador');
    }

    public function test_trazabilidad_requiere_colaborador(): void
    {
        $user = $this->usuario(['ver_reportes']);
        $this->datos($user);

        $this->actingAs($user)
            ->get(route('admin.reportes.generar', [
                'tipo' => 'trazabilidad',
                'formato' => 'pdf',
                'modo' => 'fecha',
                'fecha' => now()->toDateString(),
            ]))
            ->assertStatus(422);
    }

    public function test_bitacora_requiere_permiso_de_auditoria(): void
    {
        $user = $this->usuario(['ver_reportes']);
        $this->datos($user);

        $this->actingAs($user)
            ->get(route('admin.reportes.generar', [
                'tipo' => 'bitacora',
                'formato' => 'pdf',
                'modo' => 'periodo',
                'desde' => now()->toDateString(),
                'hasta' => now()->toDateString(),
            ]))
            ->assertForbidden();
    }
}
