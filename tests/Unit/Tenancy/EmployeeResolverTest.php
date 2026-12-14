<?php

namespace Tests\Unit\Tenancy;

use App\Models\CheckIn;
use App\Models\Device;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkCenter;
use App\Services\EmployeeResolver;
use App\Tenancy\TenantResolver;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class EmployeeResolverTest extends TestCase
{
    use InteractsWithTenancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
    }

    public function test_for_user_resolves_tenant_employee_by_central_user_id(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'consulta', ['username' => 'resolver_user']);
        $other = $this->createCoopUser($this->defaultCompany, 'consulta', ['username' => 'other_user']);

        $employee = Employee::create([
            'numero_empleado' => 'EMP-R-1',
            'nombre' => 'Ana',
            'apellido_paterno' => 'Ríos',
            'activo' => true,
            'central_user_id' => $user->getKey(),
        ]);
        Employee::create([
            'numero_empleado' => 'EMP-R-2',
            'nombre' => 'Otro',
            'apellido_paterno' => 'Colaborador',
            'activo' => true,
            'central_user_id' => $other->getKey(),
        ]);

        $resolver = app(EmployeeResolver::class);

        $this->assertSame($employee->id, $resolver->forUser($user)?->id);
        $this->assertSame('EMP-R-1', $resolver->forUser($user)?->numero_empleado);
        $this->assertNull($resolver->forUser(User::create([
            'name' => 'Sin empleado',
            'username' => 'sin_empleado_resolver',
            'email' => 'sin_empleado_resolver@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ])));
    }

    public function test_devices_for_and_user_for_employee_resolve_across_connections(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'consulta', ['username' => 'device_user']);
        $employee = Employee::create([
            'numero_empleado' => 'EMP-D-1',
            'nombre' => 'Luis',
            'apellido_paterno' => 'Díaz',
            'activo' => true,
            'central_user_id' => $user->getKey(),
        ]);
        Device::create(['uuid' => 'dev-1', 'modelo' => 'M1', 'user_id' => $user->getKey(), 'activo' => true]);
        Device::create(['uuid' => 'dev-2', 'modelo' => 'M2', 'user_id' => $user->getKey(), 'activo' => true]);
        Device::create(['uuid' => 'dev-other', 'modelo' => 'MX', 'user_id' => 9999, 'activo' => true]);

        $resolver = app(EmployeeResolver::class);

        $this->assertCount(2, $resolver->devicesFor($user));
        $this->assertSame(['dev-1', 'dev-2'], $resolver->devicesFor($user)->pluck('uuid')->sort()->values()->all());
        $this->assertSame(2, $resolver->devicesCountFor($user));
        $this->assertSame('device_user', $resolver->userForEmployee($employee)?->username);
    }

    public function test_cross_connection_user_relations_are_removed(): void
    {
        $this->assertFalse(method_exists(User::class, 'employee'));
        $this->assertFalse(method_exists(User::class, 'devices'));
        $this->assertFalse(method_exists(Employee::class, 'user'));
        $this->assertFalse(method_exists(Device::class, 'user'));
        $this->assertFalse(method_exists(CheckIn::class, 'user'));
        $this->assertFalse(method_exists(CheckIn::class, 'validator'));
    }

    public function test_visible_to_scope_uses_central_role_and_resolved_employee(): void
    {
        $centerA = WorkCenter::create([
            'nombre' => 'Centro A',
            'lat' => 20.1,
            'lng' => -103.1,
            'radio_metros' => 100,
            'activo' => true,
        ]);
        $centerB = WorkCenter::create([
            'nombre' => 'Centro B',
            'lat' => 20.2,
            'lng' => -103.2,
            'radio_metros' => 100,
            'activo' => true,
        ]);

        $consulta = $this->createCoopUser($this->defaultCompany, 'consulta', ['username' => 'scope_consulta']);
        $revisor = $this->createCoopUser($this->defaultCompany, 'revisor', ['username' => 'scope_revisor']);
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', ['username' => 'scope_admin']);

        $empConsulta = Employee::create([
            'numero_empleado' => 'EMP-C',
            'nombre' => 'Cons',
            'apellido_paterno' => 'Ult',
            'work_center_id' => $centerA->id,
            'activo' => true,
            'central_user_id' => $consulta->getKey(),
        ]);
        $empRevisor = Employee::create([
            'numero_empleado' => 'EMP-R',
            'nombre' => 'Rev',
            'apellido_paterno' => 'Isor',
            'work_center_id' => $centerA->id,
            'activo' => true,
            'central_user_id' => $revisor->getKey(),
        ]);
        $empOtro = Employee::create([
            'numero_empleado' => 'EMP-O',
            'nombre' => 'Otro',
            'apellido_paterno' => 'Emp',
            'work_center_id' => $centerB->id,
            'activo' => true,
        ]);

        $base = [
            'user_id' => $admin->getKey(),
            'tipo' => 'entrada',
            'lat' => 20.1,
            'lng' => -103.1,
            'dentro_rango' => true,
        ];

        $propia = CheckIn::create($base + ['employee_id' => $empConsulta->id, 'work_center_id' => $centerA->id]);
        $mismoCentro = CheckIn::create($base + ['employee_id' => $empRevisor->id, 'work_center_id' => $centerA->id]);
        $otroCentro = CheckIn::create($base + ['employee_id' => $empOtro->id, 'work_center_id' => $centerB->id]);

        $this->assertSame([$propia->id], CheckIn::query()->visibleTo($consulta)->pluck('id')->all());

        $revisorIds = CheckIn::query()->visibleTo($revisor)->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$propia->id, $mismoCentro->id])->sort()->values()->all(), $revisorIds);

        $adminIds = CheckIn::query()->visibleTo($admin)->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$propia->id, $mismoCentro->id, $otroCentro->id])->sort()->values()->all(), $adminIds);

        $this->assertSame([], CheckIn::query()->visibleTo(null)->pluck('id')->all());
    }

    public function test_tenant_resolver_resolves_active_membership_company_for_user(): void
    {
        $user = $this->createCoopUser($this->defaultCompany, 'admin', ['username' => 'tenant_resolver_user']);

        $resolved = app(TenantResolver::class)->resolveForUser($user);

        $this->assertSame($this->defaultCompany->id, $resolved['company']->id);
        $this->assertSame('admin', $resolved['membership']->role);
        $this->assertSame($this->defaultCompany->id, $resolved['membership']->company_id);
    }
}
