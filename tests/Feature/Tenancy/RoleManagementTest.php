<?php

namespace Tests\Feature\Tenancy;

use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use App\Models\User;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use InteractsWithTenancy;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
        $this->admin = $this->createCoopUser($this->defaultCompany, 'admin', [
            'username' => 'role_admin',
        ]);
    }

    public function test_cooperative_role_list_excludes_central_shared_roles(): void
    {
        $custom = Role::create(['name' => 'supervisor', 'guard_name' => 'web']);

        $this->actingAs($this->admin);

        $visible = RoleResource::getEloquentQuery()->pluck('name')->all();

        $this->assertContains('supervisor', $visible);
        $this->assertNotContains('super_admin', $visible);
        $this->assertNotContains('admin', $visible);
        $this->assertNotContains('revisor', $visible);
        $this->assertNotContains('consulta', $visible);

        $this->get('/admin/roles')
            ->assertOk()
            ->assertDontSee('super_admin');
    }

    public function test_cooperative_admin_cannot_edit_or_delete_central_shared_roles(): void
    {
        $this->actingAs($this->admin);

        foreach (['super_admin', 'admin', 'revisor', 'consulta'] as $name) {
            $role = Role::query()->where('name', $name)->firstOrFail();

            $this->assertFalse(RoleResource::canEdit($role), "Expected {$name} role to be non-editable.");
            $this->assertFalse(RoleResource::canDelete($role), "Expected {$name} role to be non-deletable.");
        }

        $superAdmin = Role::query()->where('name', 'super_admin')->firstOrFail();

        $this->get('/admin/roles/'.$superAdmin->getKey().'/edit')->assertNotFound();
    }

    public function test_cooperative_admin_can_manage_custom_role(): void
    {
        $custom = Role::create(['name' => 'supervisor', 'guard_name' => 'web']);

        $this->actingAs($this->admin);

        $this->assertTrue(RoleResource::canEdit($custom));
        $this->assertTrue(RoleResource::canDelete($custom));

        $this->get('/admin/roles/'.$custom->getKey().'/edit')->assertOk();
    }
}
