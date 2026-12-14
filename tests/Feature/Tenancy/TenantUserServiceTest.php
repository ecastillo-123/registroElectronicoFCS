<?php

namespace Tests\Feature\Tenancy;

use App\Models\Employee;
use App\Models\Membership;
use App\Models\User;
use App\Models\WorkCenter;
use App\Services\TenantUserService;
use App\Tenancy\TenantManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class TenantUserServiceTest extends TestCase
{
    use InteractsWithTenancy;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
        $this->admin = $this->createCoopUser($this->defaultCompany, 'admin', ['username' => 'tenant_admin']);
    }

    private function service(): TenantUserService
    {
        return app(TenantUserService::class);
    }

    private function makeWorkCenter(string $nombre = 'Sucursal'): WorkCenter
    {
        return WorkCenter::create([
            'nombre' => $nombre,
            'lat' => 20.1,
            'lng' => -103.1,
            'radio_metros' => 120,
            'activo' => true,
        ]);
    }

    private function makeEmployee(?WorkCenter $center = null, ?string $numero = null): Employee
    {
        $center ??= $this->makeWorkCenter();

        return Employee::create([
            'numero_empleado' => $numero ?? 'EMP-'.bin2hex(random_bytes(3)),
            'nombre' => 'Colaborador',
            'apellido_paterno' => 'Prueba',
            'email' => 'colaborador_'.bin2hex(random_bytes(3)).'@test.test',
            'work_center_id' => $center->id,
            'activo' => true,
        ]);
    }

    public function test_create_links_central_user_membership_and_tenant_employee(): void
    {
        $employee = $this->makeEmployee();

        $result = $this->service()->create($this->admin, [
            'name' => 'Nuevo Revisor',
            'username' => 'nuevo_revisor',
            'email' => 'nuevo_revisor@test.test',
            'role' => 'revisor',
            'employee_id' => $employee->id,
            'password' => 'temporal123',
        ]);

        $user = $result['user'];

        $this->assertSame('nuevo_revisor', $user->username);
        $this->assertSame('nuevo_revisor@test.test', $user->email);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('temporal123', $user->password));
        $this->assertSame('temporal123', $result['temporary_password']);
        $this->assertTrue($user->hasRole('revisor'));

        $membership = Membership::query()
            ->where('user_id', $user->getKey())
            ->where('company_id', $this->defaultCompany->getKey())
            ->first();

        $this->assertNotNull($membership);
        $this->assertSame('revisor', $membership->role);
        $this->assertTrue($membership->active);
        $this->assertSame($user->getKey(), $employee->fresh()->central_user_id);
    }

    public function test_create_generates_temporary_password_when_omitted(): void
    {
        $employee = $this->makeEmployee();

        $result = $this->service()->create($this->admin, [
            'name' => 'Nueva Consulta',
            'username' => 'nueva_consulta',
            'email' => '',
            'role' => 'consulta',
            'employee_id' => $employee->id,
        ]);

        $user = $result['user'];

        $this->assertSame(8, strlen($result['temporary_password']));
        $this->assertTrue(Hash::check($result['temporary_password'], $user->password));
        $this->assertTrue($user->must_change_password);
        $this->assertSame($employee->email, $user->email);
        $this->assertTrue($user->hasRole('consulta'));
    }

    public function test_mandatory_colaborador_rejected_when_tenant_has_employees(): void
    {
        $this->makeEmployee();
        $usersBefore = User::query()->count();
        $membershipsBefore = Membership::query()->count();

        try {
            $this->service()->create($this->admin, [
                'name' => 'Sin Colaborador',
                'username' => 'sin_colaborador',
                'email' => 'sin_colaborador@test.test',
                'role' => 'consulta',
            ]);
            $this->fail('Expected validation exception for missing colaborador.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('employee_id', $exception->errors());
        }

        $this->assertSame($usersBefore, User::query()->count());
        $this->assertSame($membershipsBefore, Membership::query()->count());
    }

    public function test_bootstrap_exception_allows_creation_without_colaborador_when_tenant_is_empty(): void
    {
        $company = $this->createTenantCompany('empty-coop', 'Vacía');
        $companyAdmin = $this->createCoopUser($company, 'admin', ['username' => 'empty_admin']);
        app(TenantManager::class)->connect($company);

        $this->assertSame(0, Employee::query()->count());

        $result = $this->service()->create($companyAdmin, [
            'name' => 'Bootstrap Secundario',
            'username' => 'bootstrap_secondary',
            'email' => 'bootstrap_secondary@test.test',
            'role' => 'admin',
            'password' => 'temporal123',
        ]);

        $this->assertTrue($result['user']->hasRole('admin'));
        $this->assertTrue($result['membership']->active);
        $this->assertNull($result['employee']);
    }

    public function test_super_admin_role_is_rejected(): void
    {
        $employee = $this->makeEmployee();
        $usersBefore = User::query()->count();

        try {
            $this->service()->create($this->admin, [
                'name' => 'Intento Super',
                'username' => 'intento_super',
                'email' => 'intento_super@test.test',
                'role' => 'super_admin',
                'employee_id' => $employee->id,
                'password' => 'temporal123',
            ]);
            $this->fail('Expected validation exception for super_admin assignment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        $this->assertSame($usersBefore, User::query()->count());
        $this->assertNull($employee->fresh()->central_user_id);
    }

    public function test_foreign_work_center_is_rejected(): void
    {
        $ownCenter = $this->makeWorkCenter('Propia A');
        $employee = $this->makeEmployee($ownCenter);

        $companyB = $this->createTenantCompany('foreign-coop', 'Foránea');
        app(TenantManager::class)->connect($companyB);
        $foreignCenter = $this->makeWorkCenter('Foránea 1');
        $foreignCenter2 = $this->makeWorkCenter('Foránea 2');
        $foreignId = $foreignCenter2->id;

        $this->assertNotSame($ownCenter->id, $foreignId);
        $this->connectTenant($this->defaultCompany);

        $usersBefore = User::query()->count();

        try {
            $this->service()->create($this->admin, [
                'name' => 'Sucursal Foránea',
                'username' => 'sucursal_foranea',
                'email' => 'sucursal_foranea@test.test',
                'role' => 'revisor',
                'employee_id' => $employee->id,
                'work_center_id' => $foreignId,
                'password' => 'temporal123',
            ]);
            $this->fail('Expected validation exception for foreign work center.');
        } catch (ValidationException $exception) {
            $this->assertTrue(
                array_key_exists('work_center_id', $exception->errors())
                || array_key_exists('employee_id', $exception->errors())
            );
        }

        $this->assertSame($usersBefore, User::query()->count());
        $this->assertNull($employee->fresh()->central_user_id);
    }

    public function test_foreign_employee_id_link_is_rejected(): void
    {
        $ownCenter = $this->makeWorkCenter('Propia Empleados');
        $this->makeEmployee($ownCenter);

        $companyB = $this->createTenantCompany('foreign-employee-coop', 'Foránea Empleados');
        app(TenantManager::class)->connect($companyB);
        $foreignCenter = $this->makeWorkCenter('Foránea Empleados');
        $this->makeEmployee($foreignCenter);
        $foreignEmployee = $this->makeEmployee($foreignCenter);
        $foreignId = $foreignEmployee->id;

        $this->connectTenant($this->defaultCompany);
        $this->assertNull(Employee::query()->find($foreignId));

        $usersBefore = User::query()->count();
        $membershipsBefore = Membership::query()->count();

        try {
            $this->service()->create($this->admin, [
                'name' => 'Empleado Foráneo',
                'username' => 'empleado_foraneo',
                'email' => 'empleado_foraneo@test.test',
                'role' => 'revisor',
                'employee_id' => $foreignId,
                'password' => 'temporal123',
            ]);
            $this->fail('Expected validation exception for foreign employee ID.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('employee_id', $exception->errors());
        }

        $this->assertSame($usersBefore, User::query()->count());
        $this->assertSame($membershipsBefore, Membership::query()->count());

        $this->connectTenant($companyB);
        $this->assertNull($foreignEmployee->fresh()->central_user_id);
    }

    public function test_tenant_failure_compensates_central_user_and_membership(): void
    {
        $employee = $this->makeEmployee();
        $usersBefore = User::query()->count();
        $membershipsBefore = Membership::query()->count();

        DB::connection('tenant')->statement(
            "CREATE TRIGGER fail_employee_link BEFORE UPDATE OF central_user_id ON employees WHEN NEW.central_user_id IS NOT NULL BEGIN SELECT RAISE(ABORT, 'link failed'); END;"
        );

        try {
            $this->service()->create($this->admin, [
                'name' => 'Falla Compensada',
                'username' => 'falla_compensada',
                'email' => 'falla_compensada@test.test',
                'role' => 'revisor',
                'employee_id' => $employee->id,
                'password' => 'temporal123',
            ]);
            $this->fail('Expected tenant link failure.');
        } catch (\Throwable $exception) {
            $this->assertTrue(
                $exception instanceof QueryException || str_contains($exception->getMessage(), 'link failed')
            );
        }

        $this->assertNull(User::query()->where('username', 'falla_compensada')->first());
        $this->assertSame($usersBefore, User::query()->count());
        $this->assertSame($membershipsBefore, Membership::query()->count());
        $this->assertNull($employee->fresh()->central_user_id);
    }

    public function test_non_admin_actor_is_forbidden(): void
    {
        $employee = $this->makeEmployee();
        $consulta = $this->createCoopUser($this->defaultCompany, 'consulta', ['username' => 'actor_consulta']);

        $this->expectException(AuthorizationException::class);

        $this->service()->create($consulta, [
            'name' => 'No Permitido',
            'username' => 'no_permitido',
            'email' => 'no_permitido@test.test',
            'role' => 'consulta',
            'employee_id' => $employee->id,
        ]);
    }

    public function test_update_and_deactivate_user_within_own_cooperativa(): void
    {
        $employeeOne = $this->makeEmployee();
        $created = $this->service()->create($this->admin, [
            'name' => 'Usuario Editable',
            'username' => 'usuario_editable',
            'email' => 'usuario_editable@test.test',
            'role' => 'revisor',
            'employee_id' => $employeeOne->id,
            'password' => 'temporal123',
        ]);

        $employeeTwo = $this->makeEmployee();
        $token = $created['user']->createToken('test')->plainTextToken;
        $this->assertNotNull($token);

        $updated = $this->service()->update($this->admin, $created['user'], [
            'name' => 'Usuario Editado',
            'username' => 'usuario_editado',
            'email' => 'usuario_editado@test.test',
            'role' => 'consulta',
            'employee_id' => $employeeTwo->id,
            'generate_password' => true,
            'is_active' => true,
        ]);

        $this->assertSame('Usuario Editado', $updated['user']->name);
        $this->assertSame('usuario_editado', $updated['user']->username);
        $this->assertSame('consulta', $updated['membership']->role);
        $this->assertTrue($updated['user']->hasRole('consulta'));
        $this->assertFalse($updated['user']->hasRole('revisor'));
        $this->assertNotNull($updated['temporary_password']);
        $this->assertSame(8, strlen($updated['temporary_password']));
        $this->assertTrue($updated['user']->must_change_password);
        $this->assertNull($employeeOne->fresh()->central_user_id);
        $this->assertSame($updated['user']->getKey(), $employeeTwo->fresh()->central_user_id);

        $this->service()->deactivate($this->admin, $updated['user']);

        $this->assertFalse($updated['user']->fresh()->is_active);
        $this->assertFalse($updated['membership']->fresh()->active);
        $this->assertSame(0, $updated['user']->tokens()->count());
    }

    public function test_update_compensates_tenant_link_and_central_changes_on_failure(): void
    {
        $employeeOne = $this->makeEmployee();
        $created = $this->service()->create($this->admin, [
            'name' => 'Usuario Estable',
            'username' => 'usuario_estable',
            'email' => 'usuario_estable@test.test',
            'role' => 'revisor',
            'employee_id' => $employeeOne->id,
            'password' => 'temporal123',
        ]);

        $target = $created['user'];
        $employeeTwo = $this->makeEmployee();

        DB::connection('tenant')->statement(
            "CREATE TRIGGER fail_new_link BEFORE UPDATE OF central_user_id ON employees WHEN NEW.id = {$employeeTwo->id} AND NEW.central_user_id IS NOT NULL BEGIN SELECT RAISE(ABORT, 'new link failed'); END;"
        );

        try {
            $this->service()->update($this->admin, $target, [
                'name' => 'Usuario Fallido',
                'username' => 'usuario_fallido',
                'email' => 'usuario_fallido@test.test',
                'role' => 'consulta',
                'employee_id' => $employeeTwo->id,
            ]);
            $this->fail('Expected tenant link failure during update.');
        } catch (\Throwable $exception) {
            $this->assertTrue(
                $exception instanceof QueryException || str_contains($exception->getMessage(), 'new link failed')
            );
        }

        $fresh = $target->fresh();
        $this->assertSame('Usuario Estable', $fresh->name);
        $this->assertSame('usuario_estable', $fresh->username);
        $this->assertTrue($fresh->hasRole('revisor'));
        $this->assertFalse($fresh->hasRole('consulta'));
        $this->assertSame('revisor', $created['membership']->fresh()->role);
        $this->assertSame($target->getKey(), $employeeOne->fresh()->central_user_id);
        $this->assertNull($employeeTwo->fresh()->central_user_id);
    }

    public function test_duplicate_username_is_rejected(): void
    {
        $employee = $this->makeEmployee();

        $this->expectException(ValidationException::class);

        $this->service()->create($this->admin, [
            'name' => 'Duplicado',
            'username' => 'tenant_admin',
            'email' => 'duplicado@test.test',
            'role' => 'consulta',
            'employee_id' => $employee->id,
            'password' => 'temporal123',
        ]);
    }
}
