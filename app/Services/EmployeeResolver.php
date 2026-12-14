<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Collection;

class EmployeeResolver
{
    public function forUser(User $user): ?Employee
    {
        return $this->forUserId($user->getKey());
    }

    public function forUserId(?int $userId): ?Employee
    {
        if ($userId === null) {
            return null;
        }

        return Employee::query()->where('central_user_id', $userId)->first();
    }

    /**
     * @return Collection<int, Device>
     */
    public function devicesFor(User $user): Collection
    {
        return Device::query()->where('user_id', $user->getKey())->get();
    }

    public function devicesCountFor(User $user): int
    {
        return Device::query()->where('user_id', $user->getKey())->count();
    }

    public function userForEmployee(Employee $employee): ?User
    {
        return $this->userById($employee->central_user_id !== null ? (int) $employee->central_user_id : null);
    }

    public function userById(?int $userId): ?User
    {
        if ($userId === null) {
            return null;
        }

        return User::query()->find($userId);
    }

    /**
     * @param  array<int, int>  $userIds
     * @return Collection<int, User>
     */
    public function usersByIds(array $userIds): Collection
    {
        $ids = array_values(array_filter(array_map('intval', $userIds)));

        if ($ids === []) {
            return collect();
        }

        return User::query()->whereIn('id', $ids)->get()->keyBy('id');
    }
}
