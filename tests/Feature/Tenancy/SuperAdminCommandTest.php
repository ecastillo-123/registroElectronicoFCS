<?php

namespace Tests\Feature\Tenancy;

use App\Models\Membership;
use App\Models\User;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class SuperAdminCommandTest extends TestCase
{
    use InteractsWithTenancy;

    public function test_command_creates_single_super_admin_from_options(): void
    {
        $this->artisan('tenancy:create-super-admin', [
            '--name' => 'Root Admin',
            '--email' => 'root@test.test',
            '--username' => 'root',
            '--password' => 'root-password',
        ])->assertExitCode(0);

        $user = User::query()->where('username', 'root')->firstOrFail();

        $this->assertSame('root@test.test', $user->email);
        $this->assertSame('Root Admin', $user->name);
        $this->assertTrue($user->is_active);
        $this->assertFalse($user->must_change_password);
        $this->assertTrue($user->hasRole('super_admin'));
        $this->assertSame(0, Membership::query()->where('user_id', $user->getKey())->count());
    }

    public function test_command_uses_environment_config_when_options_are_omitted(): void
    {
        config([
            'tenancy.super_admin.name' => 'Env Root',
            'tenancy.super_admin.email' => 'env_root@test.test',
            'tenancy.super_admin.username' => 'env_root',
            'tenancy.super_admin.password' => 'env-root-password',
        ]);

        $this->artisan('tenancy:create-super-admin')->assertExitCode(0);

        $user = User::query()->where('username', 'env_root')->firstOrFail();

        $this->assertSame('env_root@test.test', $user->email);
        $this->assertTrue($user->hasRole('super_admin'));
    }

    public function test_command_rejects_second_super_admin(): void
    {
        $this->artisan('tenancy:create-super-admin', [
            '--name' => 'Root One',
            '--email' => 'root1@test.test',
            '--username' => 'root1',
            '--password' => 'root-password',
        ])->assertExitCode(0);

        $this->artisan('tenancy:create-super-admin', [
            '--name' => 'Root Two',
            '--email' => 'root2@test.test',
            '--username' => 'root2',
            '--password' => 'root-password',
        ])->assertExitCode(1);

        $this->assertSame(1, User::query()->whereHas('roles', fn ($query) => $query->where('name', 'super_admin'))->count());
        $this->assertNull(User::query()->where('username', 'root2')->first());
    }

    public function test_command_fails_when_required_credentials_are_missing(): void
    {
        config([
            'tenancy.super_admin.name' => null,
            'tenancy.super_admin.email' => null,
            'tenancy.super_admin.username' => null,
            'tenancy.super_admin.password' => null,
        ]);

        $this->artisan('tenancy:create-super-admin')->assertExitCode(1);

        $this->assertSame(0, User::query()->count());
    }
}
