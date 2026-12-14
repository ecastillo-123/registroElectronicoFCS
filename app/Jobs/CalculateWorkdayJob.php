<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Employee;
use App\Services\WorkdayEngine;
use App\Tenancy\TenantManager;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CalculateWorkdayJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly int $companyId,
        public readonly int $employeeId,
        public readonly string $date,
    ) {}

    public function handle(TenantManager $tenants, WorkdayEngine $engine): void
    {
        $company = Company::query()->find($this->companyId);

        if (! $company) {
            throw new \RuntimeException("Tenant target [{$this->companyId}] not found.");
        }

        $tenants->runFor($company, function () use ($engine): void {
            $employee = Employee::query()->find($this->employeeId);

            if (! $employee) {
                return;
            }

            $engine->persist($employee, Carbon::parse($this->date));
        });
    }
}
