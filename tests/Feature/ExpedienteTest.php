<?php

namespace Tests\Feature;

use App\Livewire\GenerateExpediente;
use App\Models\CheckIn;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\User;
use App\Models\WorkCenter;
use App\Services\CorrectionService;
use App\Services\ExpedienteBuilder;
use Carbon\Carbon;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class ExpedienteTest extends TestCase
{
    use InteractsWithTenancy;

    private function usuarioConAuditoria(): User
    {
        Permission::firstOrCreate(['name' => 'ver_auditoria']);

        $user = User::create([
            'name' => 'Auditor',
            'username' => 'auditor_'.bin2hex(random_bytes(3)),
            'email' => 'auditor_'.bin2hex(random_bytes(3)).'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->givePermissionTo('ver_auditoria');
        $this->createMembership($user, $this->defaultCompany, 'admin');

        Employee::create([
            'numero_empleado' => 'EMP-AUD-'.bin2hex(random_bytes(3)),
            'nombre' => 'Auditor',
            'apellido_paterno' => 'Sistema',
            'activo' => true,
            'central_user_id' => $user->getKey(),
        ]);

        return $user;
    }

    private function empleado(?WorkCenter $centro = null): Employee
    {
        $centro ??= WorkCenter::create([
            'nombre' => 'Planta',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'radio_metros' => 150,
            'activo' => true,
        ]);

        return Employee::create([
            'numero_empleado' => 'EMP-1',
            'nombre' => 'Juan',
            'apellido_paterno' => 'Pérez',
            'work_center_id' => $centro->id,
            'activo' => true,
        ]);
    }

    public function test_pdf_route_returns_inline_pdf_for_authorized_user(): void
    {
        $user = $this->usuarioConAuditoria();
        $empleado = $this->empleado();

        CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $user->id,
            'work_center_id' => $empleado->work_center_id,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'fecha_dispositivo' => '2026-09-10 08:00:00',
        ]);

        $response = $this->actingAs($user)->get(route('admin.expediente.pdf', [
            'employee_id' => $empleado->id,
            'from' => '2026-09-01',
            'to' => '2026-09-30',
        ]));

        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('inline', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_pdf_incluye_la_columna_de_clasificacion_horaria(): void
    {
        $user = $this->usuarioConAuditoria();
        $empleado = $this->empleado();
        $empleado->update(['hora_entrada' => '09:00', 'hora_salida' => '18:00']);

        CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $user->id,
            'work_center_id' => $empleado->work_center_id,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'fecha_dispositivo' => '2026-09-10 09:20:00',
            'clasificacion_horario' => CheckIn::CLASIFICACION_TARDE,
        ]);

        $report = (new ExpedienteBuilder)->build(
            $empleado,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $html = view('pdf.expediente', ['report' => $report])->render();

        // El PDF y la vista web deben exhibir la misma informacion de jornada.
        $this->assertStringContainsString('Clasificación horario', $html);
        $this->assertStringContainsString('Tarde por 20min', $html);
        $this->assertStringNotContainsString('colspan="4"', $html);
    }

    public function test_pdf_route_is_forbidden_without_permission(): void
    {
        $empleado = $this->empleado();

        $user = User::create([
            'name' => 'Sin permiso',
            'username' => 'sinpermiso_'.bin2hex(random_bytes(3)),
            'email' => 'sinpermiso_'.bin2hex(random_bytes(3)).'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->createMembership($user, $this->defaultCompany, 'consulta');
        $empleado->update(['central_user_id' => $user->getKey()]);

        $this->actingAs($user)
            ->get(route('admin.expediente.pdf', [
                'employee_id' => $empleado->id,
                'from' => '2026-09-01',
                'to' => '2026-09-30',
            ]))
            ->assertForbidden();
    }

    public function test_search_is_gated_until_minimum_length(): void
    {
        $empleado = $this->empleado();

        $corto = Livewire::test(GenerateExpediente::class)->set('employeeSearch', 'Ju');
        $this->assertTrue($corto->viewData('employeeResults')->isEmpty());

        $largo = Livewire::test(GenerateExpediente::class)->set('employeeSearch', 'Juan');
        $this->assertTrue($largo->viewData('employeeResults')->contains('id', $empleado->id));
    }

    public function test_generate_fails_when_end_date_is_before_start_date(): void
    {
        $empleado = $this->empleado();

        Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-10')
            ->set('end_date', '2026-09-01')
            ->call('generate')
            ->assertHasErrors('end_date');
    }

    public function test_generate_stores_report_with_pdf_url_and_date_range(): void
    {
        $user = $this->usuarioConAuditoria();
        $empleado = $this->empleado();

        CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $user->id,
            'work_center_id' => $empleado->work_center_id,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'fecha_dispositivo' => '2026-09-10 08:00:00',
        ]);
        CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $user->id,
            'work_center_id' => $empleado->work_center_id,
            'tipo' => 'salida',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'fecha_dispositivo' => '2026-09-10 16:00:00',
        ]);

        $this->actingAs($user);

        $component = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate')
            ->assertHasNoErrors();

        $report = $component->get('report');

        $this->assertSame('01/09/2026 — 30/09/2026', $report['period']);
        $this->assertSame('2026-09-01', $report['start_date']);
        $this->assertSame('2026-09-30', $report['end_date']);
        $this->assertSame(2, $report['total']);
        $this->assertStringContainsString(
            route('admin.expediente.pdf', [
                'employee_id' => $empleado->id,
                'from' => '2026-09-01',
                'to' => '2026-09-30',
            ]),
            $report['pdf_url'],
        );
    }

    private function supervisor(string $name = 'Supervisor Uno'): User
    {
        $user = User::create([
            'name' => $name,
            'username' => strtolower(str_replace(' ', '.', $name)).'_'.bin2hex(random_bytes(2)),
            'email' => strtolower(str_replace(' ', '.', $name)).'_'.bin2hex(random_bytes(2)).'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->createMembership($user, $this->defaultCompany, 'revisor');

        return $user;
    }

    private function checada(Employee $empleado, User $user, string $fecha = '2026-09-10 08:00:00'): CheckIn
    {
        return CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $user->id,
            'work_center_id' => $empleado->work_center_id,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'fecha_dispositivo' => $fecha,
        ]);
    }

    private function solicitudCorreccion(
        Employee $empleado,
        User $solicitante,
        ?CheckIn $checkIn = null,
        string $createdAt = '2026-09-15 10:30:00',
        string $tipoPropuesto = 'salida',
        string $fechaPropuesta = '2026-09-10 17:30:00',
    ): CorrectionRequest {
        $checkIn ??= $this->checada($empleado, $solicitante);

        $correction = CorrectionRequest::create([
            'employee_id' => $empleado->id,
            'check_in_id' => $checkIn->id,
            'tipo_propuesto' => $tipoPropuesto,
            'fecha_hora_propuesta' => $fechaPropuesta,
            'motivo' => 'El empleado salió después de su turno',
            'estado' => 'pendiente',
            'solicitado_por' => $solicitante->id,
        ]);

        $correction->forceFill(['created_at' => $createdAt])->save();

        return $correction;
    }

    public function test_corrections_appear_in_report_with_expected_shape(): void
    {
        $empleado = $this->empleado();
        $supervisor = $this->supervisor();
        $checkIn = $this->checada($empleado, $supervisor);
        $correction = $this->solicitudCorreccion($empleado, $supervisor, $checkIn);

        app(CorrectionService::class)->resolver($correction, $supervisor, true);

        $report = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate')
            ->get('report');

        $this->assertCount(1, $report['corrections']);

        $row = $report['corrections'][0];

        $this->assertSame('15/09/2026 10:30', $row['requested_at']);
        $this->assertSame('Supervisor Uno', $row['actor']);
        $this->assertSame('entrada', $row['tipo_anterior']);
        $this->assertSame('salida', $row['tipo_nuevo']);
        $this->assertSame('10/09/2026 08:00', $row['fecha_hora_anterior']);
        $this->assertSame('10/09/2026 17:30', $row['fecha_hora_nueva']);
        $this->assertSame('Aprobado', $row['estado_label']);
        $this->assertSame('El empleado salió después de su turno', $row['motivo']);
        $this->assertTrue($row['is_aprobado']);
    }

    public function test_pending_correction_shows_the_records_current_value_as_previous(): void
    {
        $empleado = $this->empleado();
        $supervisor = $this->supervisor();

        // Registro actual: entrada a las 08:00 del 10/09.
        $checkIn = $this->checada($empleado, $supervisor, '2026-09-10 08:00:00');

        // La solicitud sigue PENDIENTE: no hay efecto ni snapshot historico, asi que
        // el "antes" debe ser el valor actual del registro que se propone cambiar.
        $this->solicitudCorreccion($empleado, $supervisor, $checkIn);

        $report = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate')
            ->get('report');

        $row = $report['corrections'][0];

        $this->assertSame('pendiente', $row['estado']);
        $this->assertSame('entrada', $row['tipo_anterior']);
        $this->assertSame('10/09/2026 08:00', $row['fecha_hora_anterior']);
        $this->assertSame('salida', $row['tipo_nuevo']);
        $this->assertSame('10/09/2026 17:30', $row['fecha_hora_nueva']);
    }

    public function test_rejected_correction_shows_the_rejection_date(): void
    {
        $empleado = $this->empleado();
        $supervisor = $this->supervisor();
        $correction = $this->solicitudCorreccion($empleado, $supervisor);

        // El rechazo tambien sella `aprobado_at`, asi que la fecha de resolucion
        // debe mostrarse igual que en una aprobacion.
        app(CorrectionService::class)->resolver($correction, $supervisor, false);

        $component = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate');

        $row = $component->get('report')['corrections'][0];

        $this->assertSame('rechazado', $row['estado']);
        $this->assertSame('Rechazado', $row['estado_label']);
        $this->assertTrue($row['is_resuelto']);
        $this->assertNotSame('—', $row['resolved_at']);

        // Y la fecha sale efectivamente renderizada en la seccion.
        $this->assertStringContainsString('Rechazado el '.$row['resolved_at'], $component->html());
    }

    public function test_unresolved_correction_has_no_resolution_date(): void
    {
        $empleado = $this->empleado();
        $supervisor = $this->supervisor();
        $this->solicitudCorreccion($empleado, $supervisor);

        $component = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate');

        $row = $component->get('report')['corrections'][0];

        $this->assertSame('pendiente', $row['estado']);
        $this->assertFalse($row['is_resuelto']);
        $this->assertSame('—', $row['resolved_at']);
        $this->assertStringNotContainsString('Pendiente el', $component->html());
    }

    public function test_corrections_outside_period_are_excluded(): void
    {
        $empleado = $this->empleado();
        $supervisor = $this->supervisor();

        $this->solicitudCorreccion($empleado, $supervisor, createdAt: '2026-08-15 09:00:00');

        $report = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate')
            ->get('report');

        $this->assertSame([], $report['corrections']);
    }

    public function test_corrections_from_other_employees_are_excluded(): void
    {
        $empleado = $this->empleado();
        $supervisor = $this->supervisor();

        $otro = Employee::create([
            'numero_empleado' => 'EMP-2',
            'nombre' => 'María',
            'apellido_paterno' => 'López',
            'work_center_id' => $empleado->work_center_id,
            'activo' => true,
        ]);

        $this->solicitudCorreccion($otro, $supervisor);

        $report = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate')
            ->get('report');

        $this->assertSame([], $report['corrections']);
    }

    public function test_corrections_section_is_visible_with_empty_state_when_none(): void
    {
        $empleado = $this->empleado();

        $html = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate')
            ->html();

        $this->assertStringContainsString('Histórico de solicitudes de corrección', $html);
        $this->assertStringContainsString('Sin solicitudes de corrección registradas en el periodo.', $html);
    }

    public function test_corrections_section_is_rendered_when_present(): void
    {
        $empleado = $this->empleado();
        $supervisor = $this->supervisor();
        $checkIn = $this->checada($empleado, $supervisor);
        $correction = $this->solicitudCorreccion($empleado, $supervisor, $checkIn);

        app(CorrectionService::class)->resolver($correction, $supervisor, true);

        $html = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate')
            ->html();

        $this->assertStringContainsString('Histórico de solicitudes de corrección', $html);
        $this->assertStringContainsString('Aprobado', $html);
        $this->assertStringContainsString('El empleado salió después de su turno', $html);
    }

    public function test_registros_de_jornada_show_schedule_classification(): void
    {
        $user = $this->usuarioConAuditoria();
        $empleado = $this->empleado();
        $empleado->update([
            'hora_entrada' => '09:00',
            'hora_salida' => '18:00',
        ]);

        // Entrada 1 hora antes del horario: la clasificacion almacenada es "temprano"
        // y el detalle debe mostrar la desviacion calculada.
        CheckIn::create([
            'employee_id' => $empleado->id,
            'user_id' => $user->id,
            'work_center_id' => $empleado->work_center_id,
            'tipo' => 'entrada',
            'lat' => 20.659698,
            'lng' => -103.349609,
            'dentro_rango' => true,
            'fecha_dispositivo' => '2026-09-10 08:00:00',
            'clasificacion_horario' => CheckIn::CLASIFICACION_TEMPRANO,
        ]);

        $html = Livewire::test(GenerateExpediente::class)
            ->set('employee_id', $empleado->id)
            ->set('start_date', '2026-09-01')
            ->set('end_date', '2026-09-30')
            ->call('generate')
            ->html();

        $this->assertStringContainsString('Clasificación horario', $html);
        $this->assertStringContainsString('Temprano por 1hr', $html);
    }
}
