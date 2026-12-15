<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Models\Employee;
use App\Services\EmployeeSheetExporter;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class EmployeeSheetFormTest extends TestCase
{
    use InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_create_page_shows_the_employee_sheet_and_schedule_layout(): void
    {
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'sheet_admin',
            'email' => 'sheet_admin@test.test',
        ]);

        $response = $this->actingAs($admin)->get('/admin/employees/create');

        $response->assertOk()
            ->assertSee('Ficha del colaborador')
            ->assertSee('Número de Colaborador')
            ->assertSee('Primer Apellido')
            ->assertSee('Segundo Apellido')
            ->assertSee('RFC')
            ->assertSee('CURP')
            ->assertSee('Zona salarial')
            ->assertSee('Edad / Condición')
            ->assertSee('Horario pactado')
            ->assertSee('Existe convenio de distribución de la jornada semanal')
            ->assertSee('Labora')
            ->assertSee('Modalidad')
            ->assertSee('Interrup. Inicio')
            ->assertSee('Interrup. Fin')
            ->assertSee('¿Puede Salir?')
            ->assertSee('Reposo (min)')
            ->assertSee('Efectivas')
            ->assertSee('Jornada ordinaria semanal pactada')
            ->assertSee('(*Interrupción computada por no poder salir, art. 64 LFT)')
            ->assertSee('Maternidad, lactancia y protección')
            ->assertSee('Tipo de licencia')
            ->assertSee('Permiso de paternidad')
            ->assertSee('data-day="lunes"', false)
            ->assertSee('data-efectivas="lunes"', false)
            ->assertSee('recalcularHorario', false)
            ->assertSeeInOrder(['Cancelar', 'Imprimir', 'Exportar PDF', 'Exportar Excel'])
            ->assertSee('.emp-schedule td.emp-center', false)
            ->assertDontSee('Dispositivo asignado')
            ->assertDontSee('Identificador único');
    }

    public function test_employee_sheet_exports_to_excel_and_pdf(): void
    {
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'sheet_admin_export',
            'email' => 'sheet_admin_export@test.test',
        ]);
        $this->actingAs($admin);

        $data = [
            'numero_empleado' => 'EMP-EXP-01',
            'nombre' => 'María',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Ramos',
            'rfc' => 'LORM900101ABC',
            'curp' => 'LORM900101MDFNPR09',
            'sexo' => 'mujer',
            'telefono' => '7771234567',
            'email' => 'maria@test.test',
            'area' => 'Administración',
            'departamento' => 'Recursos Humanos',
            'puesto' => 'Analista',
            'fecha_ingreso' => '2026-01-15',
            'salario_diario' => '420.00',
            'zona_salarial' => 'frontera_norte',
            'edad_condicion' => 'mayor_18',
            'jornada_pactada' => '2028_44',
            'horario_pactado' => [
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
            ],
            'estado_gestacion' => 'aplica',
            'fecha_probable_parto' => '2026-08-15',
            'tipo_licencia' => 'parto_6_6',
            'peligro_salud' => true,
        ];

        $sheet = EmployeeSheetExporter::prepare($data);

        $this->assertSame('EMP-EXP-01', $sheet['ficha'][0]['value']);
        $this->assertSame('Mujer', $sheet['ficha'][6]['value']);
        $this->assertSame('08:00', $sheet['horario'][0]['efectivas']);
        $this->assertSame('08:00 hrs', $sheet['total_semanal']);
        $this->assertNotEmpty($sheet['maternidad']);
        $this->assertSame([], $sheet['paternidad']);

        $excel = EmployeeSheetExporter::excel($data);
        $this->assertSame(200, $excel->getStatusCode());
        $this->assertStringContainsString('.xlsx', (string) $excel->headers->get('content-disposition'));

        $pdf = EmployeeSheetExporter::pdf($data);
        $this->assertInstanceOf(StreamedResponse::class, $pdf);
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringContainsString('.pdf', (string) $pdf->headers->get('content-disposition'));
    }

    public function test_schedule_effective_minutes_and_maternity_fields_are_saved_for_woman(): void
    {
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'sheet_admin_f',
            'email' => 'sheet_admin_f@test.test',
        ]);

        $this->actingAs($admin);

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'numero_empleado' => 'EMP-F-01',
                'nombre' => 'María',
                'apellido_paterno' => 'López',
                'apellido_materno' => 'Ramos',
                'rfc' => 'LORM900101ABC',
                'curp' => 'LORM900101MDFNPR09',
                'sexo' => 'mujer',
                'telefono' => '7771234567',
                'email' => 'maria@test.test',
                'area' => 'Administración',
                'departamento' => 'Recursos Humanos',
                'puesto' => 'Analista',
                'fecha_ingreso' => '2026-01-15',
                'salario_diario' => '420.00',
                'zona_salarial' => 'frontera_norte',
                'edad_condicion' => 'mayor_18',
                'jornada_pactada' => '2028_44',
                'horario_pactado' => [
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
                    'martes' => [
                        'labora' => true,
                        'modalidad' => 'discontinua',
                        'entrada' => '09:00',
                        'salida' => '17:00',
                        'puede_salir' => false,
                        'reposo_minutos' => 30,
                    ],
                ],
                'estado_gestacion' => 'aplica',
                'fecha_probable_parto' => '2026-08-15',
                'fecha_real_parto' => '2026-08-10',
                'semanas_prenatales_transferidas' => 2,
                'tipo_licencia' => 'parto_6_6',
                'fecha_lactancia' => '2027-02-10',
                'fecha_adopcion' => '2026-09-01',
                'peligro_salud' => true,
                'fecha_permiso_paternidad' => '2026-08-10',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $employee = Employee::query()->where('numero_empleado', 'EMP-F-01')->firstOrFail();

        // Monday: 9h - 60 min reposo (can leave) = 480. Interruptions do not reduce it.
        $this->assertSame(480, $employee->horario_pactado['lunes']['efectivas_minutos']);
        // Tuesday: 8h + 30 min reposo (cannot leave) = 510.
        $this->assertSame(510, $employee->horario_pactado['martes']['efectivas_minutos']);
        $this->assertFalse($employee->horario_pactado['miercoles']['labora']);
        $this->assertSame('aplica', $employee->estado_gestacion);
        $this->assertSame('2026-08-15', $employee->fecha_probable_parto?->format('Y-m-d'));
        $this->assertSame('2026-08-10', $employee->fecha_real_parto?->format('Y-m-d'));
        $this->assertSame(2, (int) $employee->semanas_prenatales_transferidas);
        $this->assertSame('parto_6_6', $employee->tipo_licencia);
        $this->assertSame('2027-02-10', $employee->fecha_lactancia?->format('Y-m-d'));
        $this->assertSame('2026-09-01', $employee->fecha_adopcion?->format('Y-m-d'));
        $this->assertTrue((bool) $employee->peligro_salud);
        $this->assertNull($employee->fecha_permiso_paternidad);
    }

    public function test_man_clears_maternity_fields_and_keeps_paternity_date(): void
    {
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'sheet_admin_m',
            'email' => 'sheet_admin_m@test.test',
        ]);

        $this->actingAs($admin);

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'numero_empleado' => 'EMP-M-01',
                'nombre' => 'Carlos',
                'apellido_paterno' => 'Mendoza',
                'sexo' => 'hombre',
                'estado_gestacion' => 'aplica',
                'fecha_probable_parto' => '2026-08-15',
                'fecha_permiso_paternidad' => '2026-08-10',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $employee = Employee::query()->where('numero_empleado', 'EMP-M-01')->firstOrFail();

        $this->assertSame('hombre', $employee->sexo);
        $this->assertNull($employee->estado_gestacion);
        $this->assertNull($employee->fecha_probable_parto);
        $this->assertFalse((bool) $employee->peligro_salud);
        $this->assertSame('2026-08-10', $employee->fecha_permiso_paternidad?->format('Y-m-d'));
    }

    public function test_required_fields_are_validated_on_the_sheet_form(): void
    {
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'sheet_admin_req',
            'email' => 'sheet_admin_req@test.test',
        ]);

        $this->actingAs($admin);

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'numero_empleado' => '',
                'nombre' => '',
                'apellido_paterno' => '',
            ])
            ->call('create')
            ->assertHasFormErrors(['numero_empleado', 'nombre', 'apellido_paterno']);

        $this->assertSame(0, DB::connection('tenant')->table('employees')->count());
    }

    public function test_edit_page_hydrates_the_new_employee_sheet_fields(): void
    {
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'sheet_admin_edit',
            'email' => 'sheet_admin_edit@test.test',
        ]);

        $employee = Employee::create([
            'numero_empleado' => 'EMP-EDIT-01',
            'nombre' => 'Laura',
            'apellido_paterno' => 'Sánchez',
            'rfc' => 'SALR900101ABC',
            'curp' => 'SALR900101MDFNPR09',
            'sexo' => 'mujer',
            'zona_salarial' => 'salario_minimo_general',
            'edad_condicion' => 'mayor_18',
            'jornada_pactada' => '2030_40',
            'salario_diario' => '500.00',
            'horario_pactado' => [
                'lunes' => [
                    'labora' => true,
                    'modalidad' => 'continua',
                    'entrada' => '08:00',
                    'salida' => '16:00',
                    'interrupcion_inicio' => null,
                    'interrupcion_fin' => null,
                    'puede_salir' => false,
                    'reposo_minutos' => 30,
                ],
            ],
            'estado_gestacion' => 'aplica',
            'fecha_probable_parto' => '2026-08-15',
            'activo' => true,
            'central_user_id' => $admin->getKey(),
        ]);

        $this->actingAs($admin);

        $this->get("/admin/employees/{$employee->getKey()}/edit")
            ->assertOk()
            ->assertSee('Ficha del colaborador')
            ->assertSee('SALR900101ABC')
            ->assertSee('SALR900101MDFNPR09')
            ->assertSee('value="mujer"', false);

        Livewire::test(EditEmployee::class, ['record' => $employee->getKey()])
            ->assertFormSet([
                'numero_empleado' => 'EMP-EDIT-01',
                'rfc' => 'SALR900101ABC',
                'sexo' => 'mujer',
                'jornada_pactada' => '2030_40',
            ]);
    }
}
