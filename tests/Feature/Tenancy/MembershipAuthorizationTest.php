<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Resources\Users\UserResource;
use App\Models\CheckIn;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkCenter;
use App\Tenancy\TenantManager;
use App\Tenancy\TenantResolver;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class MembershipAuthorizationTest extends TestCase
{
    use InteractsWithTenancy;

    /**
     * @return array{0: User, 1: Company}
     */
    private function conflictingUser(): array
    {
        $this->seedRolesAndPermissions();
        $companyB = $this->createTenantCompany('auth-coop-b', 'Auth Coop B');

        $user = User::create([
            'name' => 'Conflicto',
            'username' => 'conflict_user',
            'email' => 'conflict_user@test.test',
            'password' => 'password',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('admin');

        $this->createMembership($user, $this->defaultCompany, 'consulta');
        $this->createMembership($user, $companyB, 'admin');

        return [$user, $companyB];
    }

    public function test_authorization_uses_active_membership_role_instead_of_global_role(): void
    {
        [$user, $companyB] = $this->conflictingUser();

        $resolved = app(TenantResolver::class)->resolveForUser($user);
        $this->assertSame($this->defaultCompany->getKey(), $resolved['company']->getKey());
        $this->assertSame('consulta', $resolved['membership']->role);

        $this->actingAs($user);

        // No explicit context: falls back to the first active membership.
        $this->assertTrue($user->hasRole('consulta'));
        $this->assertFalse($user->hasRole('admin'));
        $this->assertFalse($user->can('gestionar_usuarios'));
        $this->assertFalse(UserResource::canViewAny());

        $this->connectTenant($this->defaultCompany, $user, 'consulta');
        $this->assertFalse($user->can('ver_auditoria'));
        $this->assertFalse(UserResource::canViewAny());

        $this->connectTenant($companyB, $user, 'admin');
        $this->assertTrue($user->hasRole('admin'));
        $this->assertTrue($user->can('gestionar_usuarios'));
        $this->assertTrue($user->can('ver_auditoria'));
        $this->assertTrue(UserResource::canViewAny());

        app(TenantManager::class)->reset();
    }

    public function test_checkin_visibility_uses_active_membership_role_when_global_role_differs(): void
    {
        [$user] = $this->conflictingUser();
        $admin = $this->createCoopUser($this->defaultCompany, 'admin', ['username' => 'scope_admin_conflict']);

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

        $ownEmployee = Employee::create([
            'numero_empleado' => 'CONF-OWN',
            'nombre' => 'Propia',
            'apellido_paterno' => 'Marca',
            'work_center_id' => $centerA->id,
            'activo' => true,
            'central_user_id' => $user->getKey(),
        ]);
        $otherEmployee = Employee::create([
            'numero_empleado' => 'CONF-OTHER',
            'nombre' => 'Ajena',
            'apellido_paterno' => 'Marca',
            'work_center_id' => $centerB->id,
            'activo' => true,
        ]);

        $ownCheckIn = CheckIn::create([
            'employee_id' => $ownEmployee->id,
            'user_id' => $user->getKey(),
            'work_center_id' => $centerA->id,
            'tipo' => 'entrada',
            'lat' => 20.1,
            'lng' => -103.1,
            'dentro_rango' => true,
        ]);
        $otherCheckIn = CheckIn::create([
            'employee_id' => $otherEmployee->id,
            'user_id' => $admin->getKey(),
            'work_center_id' => $centerB->id,
            'tipo' => 'entrada',
            'lat' => 20.2,
            'lng' => -103.2,
            'dentro_rango' => true,
        ]);

        $this->connectTenant($this->defaultCompany, $user, 'consulta');
        $this->assertSame([$ownCheckIn->getKey()], CheckIn::query()->visibleTo($user)->pluck('id')->all());

        $this->connectTenant($this->defaultCompany, $user, 'admin');
        $visible = CheckIn::query()->visibleTo($user)->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$ownCheckIn->getKey(), $otherCheckIn->getKey()])->sort()->values()->all(), $visible);
    }
}
