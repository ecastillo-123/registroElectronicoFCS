<?php

namespace Tests\Feature;

use App\Filament\Resources\CorrectionRequestResource\Pages\CreateCorrectionRequest;
use App\Filament\Resources\CorrectionRequestResource\Pages\EditCorrectionRequest;
use App\Filament\Resources\CorrectionRequestResource\Pages\ListCorrectionRequests;
use App\Models\AttendanceCorrectionEffect;
use App\Models\CheckIn;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkCenter;
use App\Services\CorrectionService;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class CorreccionAplicadaTest extends TestCase
{
    use InteractsWithTenancy;

    private User $admin;

    private Employee $empleado;

    protected function setUp(): void
    {
        parent::setUp();

        $permisos = ['ver_checadas', 'validar_checadas', 'gestionar_correcciones'];
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p]);
        }
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->syncPermissions($permisos);

        $this->admin = User::create([
            'name' => 'Administrador',
            'username' => 'admin_correccion',
            'email' => 'admin@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->admin->assignRole('admin');
        $this->createMembership($this->admin, $this->defaultCompany, 'admin');

        $centro = WorkCenter::create([
            'nombre' => 'Planta',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'radio_metros' => 150,
            'activo' => true,
        ]);

        $this->empleado = Employee::create([
            'numero_empleado' => 'EMP-1',
            'nombre' => 'Juan',
            'apellido_paterno' => 'Pérez',
            'work_center_id' => $centro->id,
            'hora_entrada' => '08:00:00',
            'hora_salida' => '17:00:00',
            'activo' => true,
            'central_user_id' => $this->admin->getKey(),
        ]);
    }

    /**
     * @return array{0: CheckIn, 1: CorrectionRequest}
     */
    private function crearEscenario(): array
    {
        $checkIn = CheckIn::create([
            'employee_id' => $this->empleado->id,
            'user_id' => $this->admin->id,
            'work_center_id' => $this->empleado->work_center_id,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'distancia_metros' => 10,
            'fecha_dispositivo' => now()->setTime(8, 0, 0),
        ]);

        $correction = CorrectionRequest::create([
            'employee_id' => $this->empleado->id,
            'check_in_id' => $checkIn->id,
            'tipo_propuesto' => 'salida',
            'fecha_hora_propuesta' => now()->setTime(17, 30, 0),
            'motivo' => 'El empleado salió después de su turno',
            'estado' => 'pendiente',
            'solicitado_por' => $this->admin->id,
        ]);

        return [$checkIn, $correction];
    }

    public function test_aprobacion_admin_propaga_al_registro_original(): void
    {
        $this->actingAs($this->admin);
        [$checkIn, $correction] = $this->crearEscenario();
        $fechaOriginal = $checkIn->fecha_dispositivo;

        Livewire::test(ListCorrectionRequests::class)
            ->callTableAction('aprobar', $correction);

        $checkIn->refresh();
        $this->assertSame('salida', $checkIn->tipo);
        $this->assertTrue($checkIn->fecha_dispositivo->equalTo($correction->fecha_hora_propuesta));

        $effect = AttendanceCorrectionEffect::where('check_in_id', $checkIn->id)->firstOrFail();
        $this->assertSame('entrada', $effect->tipo_anterior);
        $this->assertTrue($effect->fecha_hora_anterior->equalTo($fechaOriginal));

        $this->assertDatabaseHas('correction_actions', [
            'correction_request_id' => $correction->id,
            'accion' => 'aprobado',
        ], 'tenant');

        $this->assertSame('aprobado', $correction->fresh()->estado);
    }

    public function test_aprobacion_api_propaga_al_registro_original(): void
    {
        [$checkIn, $correction] = $this->crearEscenario();
        $fechaOriginal = $checkIn->fecha_dispositivo;

        $token = $this->admin->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/v1/correcciones/{$correction->id}/autorizar", ['aprobar' => true])
            ->assertOk();

        $checkIn->refresh();
        $this->assertSame('salida', $checkIn->tipo);
        $this->assertTrue($checkIn->fecha_dispositivo->equalTo($correction->fecha_hora_propuesta));

        $effect = AttendanceCorrectionEffect::where('check_in_id', $checkIn->id)->firstOrFail();
        $this->assertSame('entrada', $effect->tipo_anterior);
        $this->assertTrue($effect->fecha_hora_anterior->equalTo($fechaOriginal));

        $this->assertSame('aprobado', $correction->fresh()->estado);
    }

    public function test_rechazo_no_cambia_el_registro(): void
    {
        [$checkIn, $correction] = $this->crearEscenario();
        $fechaOriginal = $checkIn->fecha_dispositivo->copy();

        $token = $this->admin->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/v1/correcciones/{$correction->id}/autorizar", ['aprobar' => false])
            ->assertOk();

        $checkIn->refresh();
        $this->assertSame('entrada', $checkIn->tipo);
        $this->assertTrue($checkIn->fecha_dispositivo->equalTo($fechaOriginal));
        $this->assertDatabaseCount('attendance_correction_effects', 0, 'tenant');
        $this->assertSame('rechazado', $correction->fresh()->estado);
    }

    public function test_fue_corregido_cambia_tras_aprobacion(): void
    {
        [$checkIn, $correction] = $this->crearEscenario();

        $this->assertFalse($checkIn->fresh('effects')->fue_corregido);

        app(CorrectionService::class)->resolver($correction, $this->admin, true);

        $this->assertTrue($checkIn->fresh('effects')->fue_corregido);
    }

    public function test_historico_de_cambios_se_renderiza(): void
    {
        [$checkIn, $correction] = $this->crearEscenario();
        app(CorrectionService::class)->resolver($correction, $this->admin, true);

        $checkIn->refresh();
        $html = view('filament.components.checkin-history', ['record' => $checkIn->fresh('effects')])->render();

        $this->assertStringContainsString('Entrada', $html);
        $this->assertStringContainsString('Salida', $html);
        $this->assertStringContainsString('Administrador', $html);

        // El detalle muestra la fecha de resolucion de la solicitud, no la de creacion
        // del efecto.
        $this->assertStringContainsString(
            'Aprobado el '.$correction->fresh()->aprobado_at->format('d/m/Y H:i'),
            $html,
        );
    }

    public function test_historico_sin_snapshot_previo_no_falla(): void
    {
        [$checkIn, $correction] = $this->crearEscenario();
        app(CorrectionService::class)->resolver($correction, $this->admin, true);

        AttendanceCorrectionEffect::where('check_in_id', $checkIn->id)
            ->update(['tipo_anterior' => null, 'fecha_hora_anterior' => null]);

        $html = view('filament.components.checkin-history', ['record' => $checkIn->fresh('effects')])->render();

        $this->assertStringContainsString('—', $html);
    }

    public function test_aprobar_una_solicitud_que_ya_tiene_efecto_no_falla(): void
    {
        [$checkIn, $correction] = $this->crearEscenario();
        $fechaOriginal = $checkIn->fecha_dispositivo;

        // Estado inconsistente heredado: la solicitud esta pendiente pero ya existe
        // un efecto suyo (attendance_correction_effects tiene indice unico por
        // correction_request_id). Aprobar debe actualizarlo, no insertar otro.
        AttendanceCorrectionEffect::create([
            'correction_request_id' => $correction->id,
            'check_in_id' => $checkIn->id,
            'tipo' => 'entrada',
            'fecha_hora' => $checkIn->fecha_dispositivo,
        ]);

        app(CorrectionService::class)->resolver($correction, $this->admin, true);

        $this->assertSame('aprobado', $correction->fresh()->estado);
        $this->assertSame('salida', $checkIn->fresh()->tipo);

        $this->assertDatabaseCount('attendance_correction_effects', 1, 'tenant');

        $effect = AttendanceCorrectionEffect::where('correction_request_id', $correction->id)->firstOrFail();
        $this->assertSame('salida', $effect->tipo);
        $this->assertSame('entrada', $effect->tipo_anterior);
        $this->assertTrue($effect->fecha_hora_anterior->equalTo($fechaOriginal));
    }

    public function test_el_estado_aprobado_no_se_puede_asignar_desde_el_formulario(): void
    {
        $this->actingAs($this->admin);
        [$checkIn, $correction] = $this->crearEscenario();

        // Al crear una solicitud no debe poder marcarse como aprobada: solo la
        // accion Aprobar aplica la correccion al registro original.
        $htmlCrear = Livewire::test(CreateCorrectionRequest::class)->html();
        $this->assertStringNotContainsString('value="aprobado"', $htmlCrear);

        // Tampoco al editar una solicitud pendiente.
        $htmlPendiente = Livewire::test(EditCorrectionRequest::class, ['record' => $correction->getRouteKey()])->html();
        $this->assertStringNotContainsString('value="aprobado"', $htmlPendiente);

        // Pero una solicitud ya aprobada muestra su estado real, no un campo vacio.
        $correction->update(['estado' => 'aprobado']);

        $htmlAprobada = Livewire::test(EditCorrectionRequest::class, ['record' => $correction->getRouteKey()])->html();
        $this->assertStringContainsString('value="aprobado"', $htmlAprobada);
    }

    public function test_pagina_check_ins_marca_fila_corregida(): void
    {
        [$checkIn, $correction] = $this->crearEscenario();
        app(CorrectionService::class)->resolver($correction, $this->admin, true);

        $this->assertTrue($checkIn->fresh('effects')->fue_corregido);

        $this->actingAs($this->admin);
        $this->get('/admin/check-ins')
            ->assertOk()
            ->assertSee('is-registro-corregido');
    }
}
