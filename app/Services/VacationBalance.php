<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveRequest;
use Carbon\CarbonInterface;

class VacationBalance
{
    /**
     * Días de vacaciones anuales que corresponden por antigüedad (LFT art. 76).
     */
    public function entitledDays(Employee $employee, ?CarbonInterface $asOf = null): int
    {
        if (! $employee->fecha_ingreso) {
            return 0;
        }

        $years = max(0, (int) $employee->fecha_ingreso->diffInYears($asOf ?? now()));

        return $this->daysForYears($years);
    }

    public function daysForYears(int $years): int
    {
        if ($years < 1) {
            return 0;
        }

        return match (true) {
            $years === 1 => 12,
            $years === 2 => 14,
            $years === 3 => 16,
            $years === 4 => 18,
            $years === 5 => 20,
            $years <= 10 => 22,
            $years <= 15 => 24,
            $years <= 20 => 26,
            $years <= 25 => 28,
            $years <= 30 => 30,
            $years <= 35 => 32,
            default => 32 + 2 * intdiv($years - 31, 5),
        };
    }

    /**
     * Días de vacaciones autorizados y disfrutados dentro del ejercicio.
     */
    public function usedDays(Employee $employee, ?int $year = null): int
    {
        $year ??= (int) now()->year;

        return (int) LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('tipo', 'vacaciones')
            ->where('estatus', 'autorizado')
            ->whereYear('fecha_inicio', $year)
            ->sum('dias');
    }

    /**
     * Días que corresponden en el ejercicio actual menos los disfrutados.
     */
    public function pendingDays(Employee $employee, ?int $year = null): int
    {
        $year ??= (int) now()->year;

        return $this->entitledDays($employee) - $this->usedDays($employee, $year);
    }
}
