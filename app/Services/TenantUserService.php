<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\User;
use App\Models\WorkCenter;
use App\Tenancy\RoleBootstrapper;
use App\Tenancy\TenantManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TenantUserService
{
    public const ROLES = ['admin', 'revisor', 'consulta'];

    public function __construct(private readonly TenantManager $tenants) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, membership: Membership, employee: ?Employee, temporary_password: string}
     */
    public function create(User $actor, array $data): array
    {
        $company = $this->resolveActorCompany($actor);

        $role = (string) ($data['role'] ?? 'consulta');
        $this->assertAllowedRole($role);

        $workCenterId = $data['work_center_id'] ?? null;
        $employee = $this->resolveEmployeeForCreation($data['employee_id'] ?? null, $workCenterId);

        $username = trim((string) ($data['username'] ?? ''));
        $this->assertUsernameAvailable($username);

        $email = trim((string) ($data['email'] ?? ''));

        if ($email === '' && $employee !== null) {
            $email = (string) ($employee->email ?? '');
        }

        if ($email === '') {
            throw ValidationException::withMessages([
                'email' => ['Debes indicar un correo electrónico o asignar un colaborador con correo.'],
            ]);
        }

        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => ["Ya existe un usuario con el correo «{$email}»."],
            ]);
        }

        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '' && $employee !== null) {
            $name = $employee->nombre_completo;
        }

        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => ['Debes indicar un nombre.'],
            ]);
        }

        $isActive = (bool) ($data['is_active'] ?? true);
        $plainPassword = filled($data['password'] ?? null)
            ? (string) $data['password']
            : Str::password(8);

        RoleBootstrapper::ensure();

        $central = DB::connection((string) config('tenancy.central_connection', 'central'));
        $user = null;
        $membership = null;
        $linked = false;

        try {
            $central->beginTransaction();

            $user = User::create([
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'password' => $plainPassword,
                'is_active' => $isActive,
                'must_change_password' => true,
            ]);
            $user->assignRole($role);

            $membership = Membership::create([
                'user_id' => $user->getKey(),
                'company_id' => $company->getKey(),
                'role' => $role,
                'active' => $isActive,
            ]);

            if ($employee !== null) {
                $employee->forceFill(['central_user_id' => $user->getKey()])->save();
                $linked = true;
            }

            $central->commit();
        } catch (\Throwable $exception) {
            if ($central->transactionLevel() > 0) {
                $central->rollBack();
            }

            if ($linked && $employee !== null) {
                try {
                    $employee->forceFill(['central_user_id' => null])->saveQuietly();
                } catch (\Throwable) {
                    // Best-effort link compensation.
                }
            }

            if ($user !== null) {
                $this->deleteUserIfPersisted($user);
            }

            throw $exception;
        }

        return [
            'user' => $user->fresh(),
            'membership' => $membership,
            'employee' => $employee?->fresh(),
            'temporary_password' => $plainPassword,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, membership: Membership, employee: ?Employee, temporary_password: ?string}
     */
    public function update(User $actor, User $target, array $data): array
    {
        $company = $this->resolveActorCompany($actor);

        if ($target->hasRole('super_admin')) {
            throw new AuthorizationException('El super administrador no puede ser administrado desde una cooperativa.');
        }

        $membership = $target->membershipFor($company);

        if (! $membership) {
            throw new AuthorizationException('El usuario no pertenece a esta cooperativa.');
        }

        $role = (string) ($data['role'] ?? $membership->role);
        $this->assertAllowedRole($role);

        $username = array_key_exists('username', $data) ? trim((string) $data['username']) : (string) $target->username;

        if ($username === '') {
            throw ValidationException::withMessages(['username' => ['Debes indicar un usuario.']]);
        }

        if (User::query()->where('username', $username)->whereKeyNot($target->getKey())->exists()) {
            throw ValidationException::withMessages(['username' => ["El usuario «{$username}» ya está en uso."]]);
        }

        $email = array_key_exists('email', $data) ? trim((string) $data['email']) : (string) $target->email;

        if ($email === '') {
            throw ValidationException::withMessages(['email' => ['Debes indicar un correo electrónico.']]);
        }

        if (User::query()->where('email', $email)->whereKeyNot($target->getKey())->exists()) {
            throw ValidationException::withMessages(['email' => ["Ya existe un usuario con el correo «{$email}»."]]);
        }

        $currentEmployee = Employee::query()->where('central_user_id', $target->getKey())->first();
        $newEmployee = $currentEmployee;

        if (array_key_exists('employee_id', $data) && $data['employee_id'] !== null) {
            $newEmployee = Employee::query()->find($data['employee_id']);

            if (! $newEmployee) {
                throw ValidationException::withMessages([
                    'employee_id' => ['El colaborador no pertenece a esta cooperativa.'],
                ]);
            }

            if ($newEmployee->central_user_id !== null && (int) $newEmployee->central_user_id !== (int) $target->getKey()) {
                throw ValidationException::withMessages([
                    'employee_id' => ['El colaborador ya está vinculado a otro usuario.'],
                ]);
            }

            if (isset($data['work_center_id']) && $data['work_center_id'] !== null) {
                if (! WorkCenter::query()->whereKey($data['work_center_id'])->exists()
                    || (int) $newEmployee->work_center_id !== (int) $data['work_center_id']) {
                    throw ValidationException::withMessages([
                        'work_center_id' => ['El centro de trabajo no pertenece a esta cooperativa o no corresponde al colaborador.'],
                    ]);
                }
            }
        }

        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $target->is_active;
        $plainPassword = null;

        if (filled($data['password'] ?? null)) {
            $plainPassword = (string) $data['password'];
        } elseif (($data['generate_password'] ?? false) === true) {
            $plainPassword = Str::password(8);
        }

        RoleBootstrapper::ensure();

        $central = DB::connection((string) config('tenancy.central_connection', 'central'));
        $oldEmployee = $currentEmployee;
        $unlinkedOld = false;
        $linkedNew = false;

        try {
            $central->beginTransaction();

            $updates = [
                'name' => array_key_exists('name', $data) ? (string) $data['name'] : $target->name,
                'username' => $username,
                'email' => $email,
                'is_active' => $isActive,
            ];

            if ($plainPassword !== null) {
                $updates['password'] = $plainPassword;
                $updates['must_change_password'] = true;
            }

            $target->forceFill($updates)->save();
            $target->syncRoles([$role]);

            $membership->forceFill([
                'role' => $role,
                'active' => $isActive,
            ])->save();

            if ($oldEmployee !== null && ($newEmployee === null || ! $oldEmployee->is($newEmployee))) {
                $oldEmployee->forceFill(['central_user_id' => null])->save();
                $unlinkedOld = true;
            }

            if ($newEmployee !== null && (int) $newEmployee->central_user_id !== (int) $target->getKey()) {
                $newEmployee->forceFill(['central_user_id' => $target->getKey()])->save();
                $linkedNew = true;
            }

            $central->commit();
        } catch (\Throwable $exception) {
            if ($central->transactionLevel() > 0) {
                $central->rollBack();
            }

            if ($linkedNew && $newEmployee !== null) {
                try {
                    $newEmployee->forceFill(['central_user_id' => null])->saveQuietly();
                } catch (\Throwable) {
                }
            }

            if ($unlinkedOld && $oldEmployee !== null) {
                try {
                    $oldEmployee->forceFill(['central_user_id' => $target->getKey()])->saveQuietly();
                } catch (\Throwable) {
                }
            }

            throw $exception;
        }

        if (! $isActive) {
            try {
                $target->tokens()->delete();
            } catch (\Throwable) {
            }
        }

        return [
            'user' => $target->fresh(),
            'membership' => $membership->fresh(),
            'employee' => $newEmployee?->fresh(),
            'temporary_password' => $plainPassword,
        ];
    }

    public function deactivate(User $actor, User $target): void
    {
        $this->update($actor, $target, ['is_active' => false]);
    }

    private function resolveActorCompany(User $actor): Company
    {
        $membership = $actor->memberships()->where('active', true)->first();

        if (! $membership) {
            throw new AuthorizationException('El actor no tiene una membresía activa.');
        }

        if ($membership->role !== 'admin') {
            throw new AuthorizationException('Solo un administrador de cooperativa puede gestionar usuarios.');
        }

        $company = $membership->company;

        if (! $company) {
            throw new AuthorizationException('La membresía no tiene cooperativa.');
        }

        $this->tenants->connect($company, $actor->getKey(), $membership->role);

        return $company;
    }

    private function assertAllowedRole(string $role): void
    {
        if (! in_array($role, self::ROLES, true)) {
            throw ValidationException::withMessages([
                'role' => ['Rol no permitido. Solo admin, revisor o consulta.'],
            ]);
        }
    }

    private function assertUsernameAvailable(string $username): void
    {
        if ($username === '') {
            throw ValidationException::withMessages([
                'username' => ['Debes indicar un usuario.'],
            ]);
        }

        if (User::query()->where('username', $username)->exists()) {
            throw ValidationException::withMessages([
                'username' => ["El usuario «{$username}» ya está en uso."],
            ]);
        }
    }

    private function resolveEmployeeForCreation(mixed $employeeId, mixed $workCenterId): ?Employee
    {
        if ($workCenterId !== null && ! WorkCenter::query()->whereKey($workCenterId)->exists()) {
            throw ValidationException::withMessages([
                'work_center_id' => ['El centro de trabajo no pertenece a esta cooperativa.'],
            ]);
        }

        if ($employeeId === null || $employeeId === '') {
            if (Employee::query()->exists()) {
                throw ValidationException::withMessages([
                    'employee_id' => ['Debes seleccionar un colaborador para vincular al usuario.'],
                ]);
            }

            return null;
        }

        $employee = Employee::query()->find($employeeId);

        if (! $employee) {
            throw ValidationException::withMessages([
                'employee_id' => ['El colaborador no pertenece a esta cooperativa.'],
            ]);
        }

        if ($employee->central_user_id !== null) {
            throw ValidationException::withMessages([
                'employee_id' => ['El colaborador ya está vinculado a otro usuario.'],
            ]);
        }

        if ($workCenterId !== null && (int) $employee->work_center_id !== (int) $workCenterId) {
            throw ValidationException::withMessages([
                'work_center_id' => ['El centro de trabajo no corresponde al colaborador seleccionado.'],
            ]);
        }

        return $employee;
    }

    private function deleteUserIfPersisted(User $user): void
    {
        try {
            if (! User::query()->whereKey($user->getKey())->exists()) {
                return;
            }

            $user->roles()->detach();
            $user->tokens()->delete();
            Membership::query()->where('user_id', $user->getKey())->delete();
            $user->delete();
        } catch (\Throwable) {
            // Best-effort cleanup.
        }
    }
}
