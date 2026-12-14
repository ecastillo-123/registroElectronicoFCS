<?php

namespace App\Services;

use App\Models\CheckIn;
use App\Models\Company;
use App\Models\Device;
use App\Models\Employee;
use App\Models\WorkCenter;
use App\Tenancy\TenantManager;

class GlobalMetricsService
{
    public function __construct(private readonly TenantManager $tenants) {}

    /**
     * Compute read-only aggregated metrics across active cooperativas on demand.
     *
     * @return array{companies: list<array<string, mixed>>, totals: array{employees: int, work_centers: int, check_ins: int, devices: int}}
     */
    public function snapshot(): array
    {
        $rows = [];
        $totals = [
            'employees' => 0,
            'work_centers' => 0,
            'check_ins' => 0,
            'devices' => 0,
        ];

        $companies = Company::query()->where('status', 'active')->orderBy('id')->get();

        foreach ($companies as $company) {
            try {
                $counts = $this->tenants->runFor($company, fn (): array => [
                    'employees' => Employee::query()->count(),
                    'work_centers' => WorkCenter::query()->count(),
                    'check_ins' => CheckIn::query()->count(),
                    'devices' => Device::query()->count(),
                ]);

                $row = [
                    'company_id' => $company->getKey(),
                    'slug' => $company->slug,
                    'nombre' => $company->nombre,
                    'available' => true,
                    'error' => null,
                    ...$counts,
                ];

                foreach ($totals as $key => $value) {
                    $totals[$key] += $counts[$key];
                }
            } catch (\Throwable $exception) {
                $row = [
                    'company_id' => $company->getKey(),
                    'slug' => $company->slug,
                    'nombre' => $company->nombre,
                    'available' => false,
                    'error' => $exception->getMessage(),
                    'employees' => 0,
                    'work_centers' => 0,
                    'check_ins' => 0,
                    'devices' => 0,
                ];
            }

            $rows[] = $row;
        }

        return [
            'companies' => $rows,
            'totals' => $totals,
        ];
    }
}
