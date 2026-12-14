<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Employee;
use App\Services\WorkdayEngine;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class CalculateWorkdays extends Command
{
    protected $signature = 'workday:calculate
                            {--date= : Fecha YYYY-MM-DD}
                            {--employee= : ID del colaborador}
                            {--tenant= : Slug de la cooperativa}
                            {--all-tenants : Ejecutar en todos los tenants activos}';

    protected $description = 'Calcula y persiste la jornada diaria de los colaboradores';

    public function handle(WorkdayEngine $engine, TenantManager $tenants): int
    {
        $companies = $this->resolveCompanies();

        if ($companies === null) {
            return self::FAILURE;
        }

        $date = $this->option('date') ?: now()->toDateString();
        $total = 0;

        foreach ($companies as $company) {
            $count = $tenants->runFor($company, function () use ($engine, $date): int {
                $employees = Employee::query()
                    ->when($this->option('employee'), fn ($query, $id) => $query->whereKey($id))
                    ->get();

                foreach ($employees as $employee) {
                    $engine->persist($employee, now()->parse($date));
                }

                return $employees->count();
            });

            $total += (int) $count;
        }

        $this->info("Se calcularon {$total} colaboradores para {$date}.");

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Company>|null
     */
    private function resolveCompanies(): ?Collection
    {
        $slug = $this->option('tenant');
        $all = (bool) $this->option('all-tenants');

        if (filled($slug) && ! $all) {
            $company = Company::query()
                ->where('slug', $slug)
                ->where('status', 'active')
                ->first();

            if (! $company) {
                $this->error("No se encontró una cooperativa activa con slug [{$slug}].");

                return null;
            }

            return collect([$company]);
        }

        if ($all) {
            return Company::query()->where('status', 'active')->orderBy('id')->get();
        }

        $this->error('Debes indicar --tenant=slug o --all-tenants. No se escribió nada.');

        return null;
    }
}
