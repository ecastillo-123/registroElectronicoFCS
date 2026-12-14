<?php

namespace Tests\Feature\Tenancy;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use InteractsWithTenancy;

    public function test_seeder_creates_roles_and_permissions_without_seeding_super_admin(): void
    {
        $this->seed();

        foreach (['admin', 'revisor', 'consulta', 'super_admin'] as $roleName) {
            $this->assertTrue(Role::query()->where('name', $roleName)->exists(), "Missing role {$roleName}");
        }

        $this->assertGreaterThanOrEqual(14, Permission::query()->count());
        $this->assertTrue(User::query()->whereHas('roles', fn ($query) => $query->where('name', 'super_admin'))->doesntExist());
        $this->assertSame(0, User::query()->count());
    }
}
