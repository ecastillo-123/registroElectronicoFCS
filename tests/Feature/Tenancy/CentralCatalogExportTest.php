<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Central\Resources\CentralAuditEventResource;
use App\Filament\Central\Resources\CentralAuditEventResource\Pages\ListCentralAuditEvents;
use App\Filament\Central\Resources\CentralCalendarDayResource;
use App\Filament\Central\Resources\CentralCalendarDayResource\Pages\ListCentralCalendarDays;
use App\Filament\Central\Resources\CentralCheckInResource;
use App\Filament\Central\Resources\CentralCheckInResource\Pages\ListCentralCheckIns;
use App\Filament\Central\Resources\CentralCorrectionRequestResource;
use App\Filament\Central\Resources\CentralCorrectionRequestResource\Pages\ListCentralCorrectionRequests;
use App\Filament\Central\Resources\CentralEmployeeResource;
use App\Filament\Central\Resources\CentralEmployeeResource\Pages\ListCentralEmployees;
use App\Filament\Central\Resources\CentralIncidentResource;
use App\Filament\Central\Resources\CentralIncidentResource\Pages\ListCentralIncidents;
use App\Filament\Central\Resources\CentralLeaveRequestResource;
use App\Filament\Central\Resources\CentralLeaveRequestResource\Pages\ListCentralLeaveRequests;
use App\Filament\Central\Resources\CentralRoleResource;
use App\Filament\Central\Resources\CentralRoleResource\Pages\ListCentralRoles;
use App\Filament\Central\Resources\CentralRuleSetResource;
use App\Filament\Central\Resources\CentralRuleSetResource\Pages\ListCentralRuleSets;
use App\Filament\Central\Resources\CentralShiftResource;
use App\Filament\Central\Resources\CentralShiftResource\Pages\ListCentralShifts;
use App\Filament\Central\Resources\CentralUserResource;
use App\Filament\Central\Resources\CentralUserResource\Pages\ListCentralUsers;
use App\Filament\Central\Resources\CentralWorkCenterResource;
use App\Filament\Central\Resources\CentralWorkCenterResource\Pages\ListCentralWorkCenters;
use App\Filament\Central\Resources\CooperativaResource\Pages\ListCooperativas;
use App\Models\AuditEvent;
use App\Models\CalendarDay;
use App\Models\CheckIn;
use App\Models\Company;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\LeaveRequest;
use App\Models\Role;
use App\Models\RuleSet;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkCenter;
use App\Services\CentralCatalogExporter;
use App\Tenancy\CentralTenantContext;
use App\Tenancy\TenantManager;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class CentralCatalogExportTest extends TestCase
{
    use InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
    }

    private function superAdmin(): User
    {
        $user = User::create([
            'name' => 'Super Admin',
            'username' => 'super_export_'.bin2hex(random_bytes(3)),
            'email' => 'super_export_'.bin2hex(random_bytes(3)).'@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('super_admin');

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function seedTenantData(Company $company, string $tag, int $actorUserId, ?int $centralUserId = null): array
    {
        return app(TenantManager::class)->runFor($company, function () use ($tag, $actorUserId, $centralUserId): array {
            $center = WorkCenter::create([
                'nombre' => "Centro {$tag}",
                'direccion' => "Direccion {$tag}",
                'lat' => 20.659698,
                'lng' => -103.349609,
                'radio_metros' => 150,
                'activo' => true,
            ]);

            $shift = Shift::create([
                'codigo' => "SHIFT-{$tag}",
                'nombre' => "Jornada {$tag}",
                'hora_inicio' => '08:00:00',
                'hora_fin' => '17:00:00',
                'activo' => true,
            ]);

            $employee = Employee::create([
                'numero_empleado' => "EMP-{$tag}",
                'nombre' => "Nombre {$tag}",
                'apellido_paterno' => 'Prueba',
                'email' => strtolower($tag).'@coop.test',
                'telefono' => '555-0100',
                'puesto' => 'Operador',
                'departamento' => 'Producción',
                'work_center_id' => $center->getKey(),
                'shift_id' => $shift->getKey(),
                'activo' => true,
                'central_user_id' => $centralUserId,
            ]);

            $checkIn = CheckIn::create([
                'employee_id' => $employee->getKey(),
                'user_id' => $actorUserId,
                'work_center_id' => $center->getKey(),
                'tipo' => CheckIn::TIPO_ENTRADA,
                'lat' => 20.659698,
                'lng' => -103.349609,
                'distancia_metros' => 12.5,
                'dentro_rango' => true,
                'fecha_dispositivo' => '2026-09-10 08:00:00',
                'nota' => "Nota {$tag}",
            ]);

            $incident = Incident::create([
                'employee_id' => $employee->getKey(),
                'check_in_id' => $checkIn->getKey(),
                'tipo' => 'retardo',
                'estado' => 'pendiente',
                'motivo' => "Motivo {$tag}",
            ]);

            $correction = CorrectionRequest::create([
                'employee_id' => $employee->getKey(),
                'check_in_id' => $checkIn->getKey(),
                'tipo_propuesto' => CheckIn::TIPO_ENTRADA,
                'fecha_hora_propuesta' => '2026-09-10 08:05:00',
                'motivo' => "Correccion {$tag}",
                'estado' => 'pendiente',
            ]);

            $leave = LeaveRequest::create([
                'employee_id' => $employee->getKey(),
                'tipo' => 'vacaciones',
                'fecha_inicio' => '2026-09-21',
                'fecha_fin' => '2026-09-22',
                'estatus' => 'pendiente',
                'nota' => "Ausencia {$tag}",
            ]);

            $calendarDay = CalendarDay::create([
                'fecha' => '2026-09-16',
                'tipo' => 'festivo',
                'etiqueta' => "Festivo {$tag}",
            ]);

            $ruleSet = RuleSet::create([
                'nombre' => "Regla {$tag}",
                'version' => 'v1',
                'vigente_desde' => '2026-01-01',
                'horas_semanales' => 40,
                'horas_diarias' => 8,
                'activo' => true,
            ]);

            $auditEvent = AuditEvent::create([
                'tipo_evento' => "evento_{$tag}",
                'tipo_entidad' => 'Employee',
                'entidad_id' => (string) $employee->getKey(),
                'actor_id' => $actorUserId,
                'ocurrido_at' => '2026-09-10 08:00:00',
                'hash' => hash('sha256', $tag),
                'hash_anterior' => null,
            ]);

            return [
                'center' => $center,
                'shift' => $shift,
                'employee' => $employee,
                'check_in' => $checkIn,
                'incident' => $incident,
                'correction' => $correction,
                'leave' => $leave,
                'calendar_day' => $calendarDay,
                'rule_set' => $ruleSet,
                'audit_event' => $auditEvent,
            ];
        });
    }

    /**
     * @return list<class-string>
     */
    private function centralListPages(): array
    {
        return [
            ListCentralAuditEvents::class,
            ListCentralCalendarDays::class,
            ListCentralCheckIns::class,
            ListCentralCorrectionRequests::class,
            ListCentralEmployees::class,
            ListCentralIncidents::class,
            ListCentralLeaveRequests::class,
            ListCentralRoles::class,
            ListCentralRuleSets::class,
            ListCentralShifts::class,
            ListCentralUsers::class,
            ListCentralWorkCenters::class,
        ];
    }

    public function test_all_central_catalog_list_pages_expose_excel_and_pdf_actions(): void
    {
        $superAdmin = $this->superAdmin();
        $this->seedTenantData($this->defaultCompany, 'ACTIONS', $superAdmin->getKey());

        app(TenantManager::class)->reset();
        app(TenantManager::class)->connectReadOnly($this->defaultCompany);
        app(CentralTenantContext::class)->setCompany($this->defaultCompany);

        Filament::setCurrentPanel(Filament::getPanel('central'));
        $this->actingAs($superAdmin);

        foreach ($this->centralListPages() as $page) {
            Livewire::test($page)
                ->assertActionVisible('exportar_excel')
                ->assertActionVisible('exportar_pdf');
        }

        Livewire::test(ListCooperativas::class)
            ->assertActionVisible('exportar_excel')
            ->assertActionVisible('exportar_pdf');
    }

    public function test_central_catalog_exporter_returns_excel_and_pdf_responses(): void
    {
        $excel = CentralCatalogExporter::excel(
            'Registros de Jornada',
            ['Fecha', 'Colaborador'],
            [['10/09/2026', 'Nombre Prueba']],
            'Cooperativa Default',
        );

        $this->assertSame(200, $excel->getStatusCode());
        $this->assertStringContainsString('.xlsx', (string) $excel->headers->get('content-disposition'));
        $this->assertStringContainsString('registros-de-jornada_', (string) $excel->headers->get('content-disposition'));

        $pdf = CentralCatalogExporter::pdf(
            'Registros de Jornada',
            ['Fecha', 'Colaborador'],
            [['10/09/2026', 'Nombre Prueba']],
            'Cooperativa Default',
        );

        $this->assertInstanceOf(StreamedResponse::class, $pdf);
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $disposition = (string) $pdf->headers->get('content-disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('registros-de-jornada_', $disposition);
        $this->assertStringContainsString('.pdf', $disposition);

        ob_start();
        $pdf->sendContent();
        $content = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $content);

        $emptyPdf = CentralCatalogExporter::pdf('Días inhábiles', ['Fecha'], [], null);

        ob_start();
        $emptyPdf->sendContent();
        $emptyContent = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $emptyContent);
    }

    public function test_central_export_headings_and_rows_use_tenant_data(): void
    {
        $superAdmin = $this->superAdmin();
        $defaultData = $this->seedTenantData($this->defaultCompany, 'DEFAULT', $superAdmin->getKey());
        $second = $this->createTenantCompany('coop-export-second', 'Cooperativa Segunda');
        $secondData = $this->seedTenantData($second, 'SECOND', $superAdmin->getKey());

        $this->assertSame(
            ['No. colaborador', 'Nombre completo', 'Correo', 'Teléfono', 'Centro de trabajo', 'Puesto', 'Departamento', 'Activo'],
            CentralEmployeeResource::exportHeadings(),
        );

        app(TenantManager::class)->connect($this->defaultCompany);
        $defaultRow = CentralEmployeeResource::exportRow($defaultData['employee']);

        $this->assertSame('EMP-DEFAULT', $defaultRow[0]);
        $this->assertSame('Nombre DEFAULT Prueba', $defaultRow[1]);
        $this->assertSame('Centro DEFAULT', $defaultRow[4]);
        $this->assertSame('Activo', $defaultRow[7]);

        app(TenantManager::class)->connect($second);
        $secondRow = CentralEmployeeResource::exportRow($secondData['employee']);

        $this->assertSame('EMP-SECOND', $secondRow[0]);
        $this->assertSame('Nombre SECOND Prueba', $secondRow[1]);
        $this->assertSame('Centro SECOND', $secondRow[4]);
        $this->assertStringNotContainsString('DEFAULT', implode(' ', $secondRow));
    }

    public function test_every_central_resource_exports_scalar_row_cells(): void
    {
        $superAdmin = $this->superAdmin();
        $coopUser = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'central_export_coop_user',
            'email' => 'central_export_coop_user@coop.test',
        ]);
        $data = $this->seedTenantData($this->defaultCompany, 'PAYLOAD', $superAdmin->getKey(), $coopUser->getKey());

        app(TenantManager::class)->connect($this->defaultCompany);
        app(CentralTenantContext::class)->setCompany($this->defaultCompany);

        $adminRole = Role::query()->where('name', 'admin')->firstOrFail();

        $cases = [
            [CentralCheckInResource::class, $data['check_in'], 'EMP-PAYLOAD'],
            [CentralIncidentResource::class, $data['incident'], 'Motivo PAYLOAD'],
            [CentralCorrectionRequestResource::class, $data['correction'], 'Correccion PAYLOAD'],
            [CentralLeaveRequestResource::class, $data['leave'], 'Ausencia PAYLOAD'],
            [CentralWorkCenterResource::class, $data['center'], 'Centro PAYLOAD'],
            [CentralEmployeeResource::class, $data['employee'], 'EMP-PAYLOAD'],
            [CentralUserResource::class, $coopUser, 'central_export_coop_user'],
            [CentralRoleResource::class, $adminRole, 'admin'],
            [CentralShiftResource::class, $data['shift'], 'SHIFT-PAYLOAD'],
            [CentralCalendarDayResource::class, $data['calendar_day'], 'Festivo PAYLOAD'],
            [CentralRuleSetResource::class, $data['rule_set'], 'Regla PAYLOAD'],
            [CentralAuditEventResource::class, $data['audit_event'], 'evento_PAYLOAD'],
        ];

        foreach ($cases as [$resource, $record, $expected]) {
            $headings = $resource::exportHeadings();
            $row = $resource::exportRow($record);

            $this->assertNotEmpty($headings, "{$resource} must define export headings.");
            $this->assertCount(count($headings), $row, "{$resource} row must match headings count.");
            $this->assertStringContainsString($expected, implode(' ', $row), "{$resource} export row is missing expected data.");

            foreach ($row as $cell) {
                $this->assertTrue(
                    is_string($cell) || is_int($cell),
                    "{$resource} export row cells must be scalar strings/ints.",
                );
            }
        }
    }
}
