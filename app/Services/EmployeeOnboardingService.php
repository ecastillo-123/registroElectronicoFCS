<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;

class EmployeeOnboardingService
{
    public function __construct(private readonly EmployeeResolver $employees) {}

    /**
     * Link the first collaborator of an empty cooperative to its admin creator
     * so the bootstrap admin does not lose panel access immediately after
     * creating the first employee.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function linkFirstEmployeeToCreator(?User $creator, array $data): array
    {
        if ($creator === null || ! $creator->is_active) {
            return $data;
        }

        if (filled($data['central_user_id'] ?? null)) {
            return $data;
        }

        if (! $creator->hasRole('admin')) {
            return $data;
        }

        if ($this->employees->forUser($creator) !== null) {
            return $data;
        }

        if (Employee::query()->exists()) {
            return $data;
        }

        $data['central_user_id'] = $creator->getKey();

        return $data;
    }
}
