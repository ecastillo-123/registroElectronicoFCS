<?php

namespace App\Models;

use App\Services\EmployeeResolver;
use App\Tenancy\TenantManager;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Traits\HasRoles;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    use HasRoles {
        hasRole as protected spatieHasRole;
    }

    protected $connection = 'central';

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_active',
        'must_change_password',
    ];

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($panel->getId() === 'central') {
            return $this->hasRole('super_admin');
        }

        if ($this->hasRole('super_admin')) {
            return false;
        }

        if (! config('tenancy.enabled', true)) {
            return $this->hasAnyRole(['admin', 'revisor', 'consulta']);
        }

        $membership = $this->activeMembership();

        return $membership !== null
            && in_array($membership->role, ['admin', 'revisor', 'consulta'], true);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function activeMembership(): ?Membership
    {
        return $this->memberships()
            ->where('active', true)
            ->orderBy('id')
            ->first();
    }

    public function membershipFor(Company|int $company): ?Membership
    {
        $companyId = $company instanceof Company ? $company->getKey() : $company;

        return $this->memberships()
            ->where('company_id', $companyId)
            ->first();
    }

    public function effectiveRole(): ?string
    {
        if ($this->spatieHasRole('super_admin')) {
            return 'super_admin';
        }

        if (! config('tenancy.enabled', true)) {
            return $this->getRoleNames()->first();
        }

        $context = app(TenantManager::class)->context();

        if ($context !== null
            && $context->userId !== null
            && (int) $context->userId === (int) $this->getKey()
            && in_array($context->role, ['admin', 'revisor', 'consulta'], true)) {
            return $context->role;
        }

        return $this->activeMembership()?->role;
    }

    public function hasRole($roles, ?string $guard = null): bool
    {
        if (! config('tenancy.enabled', true)) {
            return $this->spatieHasRole($roles, $guard);
        }

        if ($this->spatieHasRole('super_admin', $guard)) {
            return $this->roleNamesInclude($roles, 'super_admin');
        }

        $effectiveRole = $this->effectiveRole();

        return $effectiveRole !== null && $this->roleNamesInclude($roles, $effectiveRole);
    }

    public function checkPermissionTo($permission, ?string $guardName = null): bool
    {
        if (! config('tenancy.enabled', true)) {
            try {
                return $this->hasPermissionTo($permission, $guardName);
            } catch (PermissionDoesNotExist) {
                return false;
            }
        }

        try {
            if ($this->hasDirectPermission($permission)) {
                return true;
            }

            $roleName = $this->effectiveRole();

            if ($roleName === null) {
                return false;
            }

            $role = Role::query()->where('name', $roleName)->first();

            return $role !== null
                && $role->hasPermissionTo($permission, $guardName ?? $this->getDefaultGuardName());
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    private function roleNamesInclude(mixed $roles, string $expected): bool
    {
        foreach ($this->flattenRoleNames($roles) as $roleName) {
            if ($roleName === $expected) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function flattenRoleNames(mixed $roles): array
    {
        if ($roles instanceof \BackedEnum) {
            $roles = $roles->value;
        }

        if ($roles instanceof Role) {
            return [$roles->name];
        }

        if (is_string($roles)) {
            if (str_contains($roles, '|')) {
                return array_map('trim', explode('|', $roles));
            }

            return [$roles];
        }

        if ($roles instanceof Collection) {
            $roles = $roles->all();
        }

        if (is_array($roles)) {
            $names = [];

            foreach ($roles as $role) {
                array_push($names, ...$this->flattenRoleNames($role));
            }

            return $names;
        }

        if (is_int($roles)) {
            $role = Role::query()->find($roles);

            return $role !== null ? [$role->name] : [];
        }

        return [];
    }

    public function getEmpleadoNombreAttribute(): ?string
    {
        if (! config('tenancy.enabled', true) || app(TenantManager::class)->connectedCompany() === null) {
            return null;
        }

        return app(EmployeeResolver::class)->forUser($this)->nombre_completo;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }
}
