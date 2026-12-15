<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Central\Resources\CentralAuditEventResource;
use App\Filament\Central\Resources\CentralCalendarDayResource;
use App\Filament\Central\Resources\CentralCheckInResource;
use App\Filament\Central\Resources\CentralCorrectionRequestResource;
use App\Filament\Central\Resources\CentralEmployeeResource;
use App\Filament\Central\Resources\CentralIncidentResource;
use App\Filament\Central\Resources\CentralLeaveRequestResource;
use App\Filament\Central\Resources\CentralRoleResource;
use App\Filament\Central\Resources\CentralRuleSetResource;
use App\Filament\Central\Resources\CentralShiftResource;
use App\Filament\Central\Resources\CentralUserResource;
use App\Filament\Central\Resources\CentralWorkCenterResource;
use App\Models\AuditEvent;
use App\Models\CalendarDay;
use App\Models\CheckIn;
use App\Models\Company;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\LeaveRequest;
use App\Models\RuleSet;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkCenter;
use App\Tenancy\CentralTenantContext;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class CentralReadOnlyModulesTest extends TestCase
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
            'username' => 'super_root_'.bin2hex(random_bytes(3)),
            'email' => 'super_root_'.bin2hex(random_bytes(3)).'@test.test',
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

            $employee = Employee::create([
                'numero_empleado' => "EMP-{$tag}",
                'nombre' => "Nombre {$tag}",
                'apellido_paterno' => 'Prueba',
                'email' => strtolower($tag).'@coop.test',
                'work_center_id' => $center->getKey(),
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

            $shift = Shift::create([
                'codigo' => "SHIFT-{$tag}",
                'nombre' => "Jornada {$tag}",
                'hora_inicio' => '08:00:00',
                'hora_fin' => '17:00:00',
                'activo' => true,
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
                'employee' => $employee,
                'check_in' => $checkIn,
                'incident' => $incident,
                'correction' => $correction,
                'leave' => $leave,
                'shift' => $shift,
                'calendar_day' => $calendarDay,
                'rule_set' => $ruleSet,
                'audit_event' => $auditEvent,
            ];
        });
    }

    /**
     * @return array<string, class-string>
     */
    private function centralResources(): array
    {
        return [
            '/central/registros-de-jornada' => CentralCheckInResource::class,
            '/central/incidencias' => CentralIncidentResource::class,
            '/central/correcciones' => CentralCorrectionRequestResource::class,
            '/central/vacaciones-ausencias' => CentralLeaveRequestResource::class,
            '/central/centros-de-trabajo' => CentralWorkCenterResource::class,
            '/central/colaboradores' => CentralEmployeeResource::class,
            '/central/usuarios' => CentralUserResource::class,
            '/central/roles' => CentralRoleResource::class,
            '/central/jornadas' => CentralShiftResource::class,
            '/central/dias-inhabiles' => CentralCalendarDayResource::class,
            '/central/reglas-de-jornada' => CentralRuleSetResource::class,
            '/central/auditoria' => CentralAuditEventResource::class,
        ];
    }

    public function test_super_admin_can_get_all_central_read_only_resource_indexes(): void
    {
        $superAdmin = $this->superAdmin();
        $coopUser = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'central_coop_user',
            'email' => 'central_coop_user@coop.test',
        ]);

        $this->seedTenantData($this->defaultCompany, 'DEFAULT', $superAdmin->getKey(), $coopUser->getKey());

        app(TenantManager::class)->reset();

        $expectations = [
            '/central/registros-de-jornada' => ['EMP-DEFAULT', 'Centro DEFAULT'],
            '/central/incidencias' => ['Motivo DEFAULT'],
            '/central/correcciones' => ['EMP-DEFAULT'],
            '/central/vacaciones-ausencias' => ['Nombre DEFAULT', 'Vacaciones'],
            '/central/centros-de-trabajo' => ['Centro DEFAULT', 'Direccion DEFAULT'],
            '/central/colaboradores' => ['EMP-DEFAULT', 'Nombre DEFAULT', 'default@coop.test'],
            '/central/usuarios' => ['central_coop_user', 'central_coop_user@coop.test'],
            '/central/roles' => ['admin'],
            '/central/jornadas' => ['SHIFT-DEFAULT', 'Jornada DEFAULT'],
            '/central/dias-inhabiles' => ['Festivo DEFAULT'],
            '/central/reglas-de-jornada' => ['Regla DEFAULT'],
            '/central/auditoria' => ['evento_DEFAULT', 'Super Admin'],
        ];

        $this->actingAs($superAdmin);

        foreach ($this->centralResources() as $url => $resource) {
            $response = $this->withSession([
                CentralTenantContext::SESSION_KEY => $this->defaultCompany->getKey(),
            ])->get($url);

            $response->assertOk();
            $response->assertSee('Cooperativa: Cooperativa Default · Solo consulta');

            foreach ($expectations[$url] as $text) {
                $response->assertSee($text);
            }
        }

        $rolesResponse = $this->withSession([
            CentralTenantContext::SESSION_KEY => $this->defaultCompany->getKey(),
        ])->get('/central/roles');
        $rolesResponse->assertDontSee('super_admin');

        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertNull(app(TenantManager::class)->context());
    }

    public function test_central_resources_show_only_the_selected_company_data(): void
    {
        $superAdmin = $this->superAdmin();
        $second = $this->createTenantCompany('coop-second', 'Cooperativa Segunda');

        $this->seedTenantData($this->defaultCompany, 'DEFAULT', $superAdmin->getKey());
        $this->seedTenantData($second, 'SECOND', $superAdmin->getKey());

        app(TenantManager::class)->reset();

        $this->actingAs($superAdmin)
            ->withSession([CentralTenantContext::SESSION_KEY => $second->getKey()])
            ->get('/central/colaboradores')
            ->assertOk()
            ->assertSee('Cooperativa: Cooperativa Segunda · Solo consulta')
            ->assertSee('EMP-SECOND')
            ->assertSee('Nombre SECOND')
            ->assertDontSee('EMP-DEFAULT')
            ->assertDontSee('Nombre DEFAULT');

        $this->actingAs($superAdmin)
            ->withSession([CentralTenantContext::SESSION_KEY => $second->getKey()])
            ->get('/central/registros-de-jornada')
            ->assertOk()
            ->assertSee('EMP-SECOND')
            ->assertSee('Centro SECOND')
            ->assertDontSee('EMP-DEFAULT')
            ->assertDontSee('Centro DEFAULT');
    }

    public function test_central_resources_are_read_only_and_have_no_create_routes(): void
    {
        $superAdmin = $this->superAdmin();
        $this->actingAs($superAdmin);

        foreach ($this->centralResources() as $url => $resource) {
            $modelClass = $resource::getModel();
            $record = new $modelClass;

            $this->assertTrue($resource::canViewAny(), "{$resource} should be viewable by super_admin.");
            $this->assertTrue($resource::canView($record), "{$resource} should allow viewing records.");
            $this->assertFalse($resource::canCreate(), "{$resource} must not allow create.");
            $this->assertFalse($resource::canEdit($record), "{$resource} must not allow edit.");
            $this->assertFalse($resource::canDelete($record), "{$resource} must not allow delete.");
            $this->assertFalse($resource::canDeleteAny(), "{$resource} must not allow bulk delete.");
        }

        $this->get('/central/colaboradores/create')->assertNotFound();
        $this->get('/central/registros-de-jornada/create')->assertNotFound();
        $this->get('/central/colaboradores/1/edit')->assertNotFound();
    }

    public function test_cooperative_admin_is_forbidden_from_central_read_only_resources(): void
    {
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'coop_central_readonly_denied',
        ]);

        $this->actingAs($admin);

        $this->assertFalse(CentralEmployeeResource::canViewAny());
        $this->assertFalse(CentralCheckInResource::canViewAny());

        foreach (array_keys($this->centralResources()) as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_tenant_resource_queries_are_empty_without_a_connected_company(): void
    {
        $this->seedTenantData($this->defaultCompany, 'GUARD', 1);

        app(TenantManager::class)->reset();

        $this->assertSame(0, CentralEmployeeResource::getEloquentQuery()->count());
        $this->assertSame(0, CentralCheckInResource::getEloquentQuery()->count());
        $this->assertSame(0, CentralUserResource::getEloquentQuery()->count());
        $this->assertGreaterThan(0, CentralRoleResource::getEloquentQuery()->count());
    }

    public function test_central_resource_falls_back_to_first_active_company_without_session(): void
    {
        $superAdmin = $this->superAdmin();
        $this->seedTenantData($this->defaultCompany, 'FALLBACK', $superAdmin->getKey());

        app(TenantManager::class)->reset();

        $this->actingAs($superAdmin)
            ->get('/central/colaboradores')
            ->assertOk()
            ->assertSee('Cooperativa: Cooperativa Default · Solo consulta')
            ->assertSee('EMP-FALLBACK');
    }
}
