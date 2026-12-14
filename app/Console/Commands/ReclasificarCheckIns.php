<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CheckIn;
use App\Models\Company;
use App\Services\ClasificadorHorario;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class ReclasificarCheckIns extends Command
{
    protected $signature = 'checkins:reclasificar
                            {--tenant= : Slug de la cooperativa}
                            {--all-tenants : Ejecutar en todos los tenants activos}';

    protected $description = 'Reclasifica los registros históricos según el horario de cada colaborador';

    public function handle(TenantManager $tenants): int
    {
        $companies = $this->resolveCompanies();

        if ($companies === null) {
            return self::FAILURE;
        }

        $totalProcesados = 0;
        $totalActualizados = 0;

        foreach ($companies as $company) {
            [$procesados, $actualizados] = $tenants->runFor($company, function (): array {
                $actualizados = 0;
                $procesados = 0;

                CheckIn::query()
                    ->whereHas('employee', function ($query): void {
                        $query->whereNotNull('hora_entrada')
                            ->whereNotNull('hora_salida');
                    })
                    ->with('employee')
                    ->chunkById(100, function ($checkIns) use (&$actualizados, &$procesados): void {
                        foreach ($checkIns as $checkIn) {
                            $procesados++;

                            $nuevaClasificacion = ClasificadorHorario::clasificar(
                                $checkIn->employee,
                                $checkIn->fecha_dispositivo ?? $checkIn->created_at,
                                $checkIn->tipo,
                            );

                            if ($checkIn->clasificacion_horario !== $nuevaClasificacion) {
                                $checkIn->clasificacion_horario = $nuevaClasificacion;
                                $checkIn->saveQuietly();
                                $actualizados++;
                            }
                        }
                    });

                return [$procesados, $actualizados];
            });

            $totalProcesados += (int) $procesados;
            $totalActualizados += (int) $actualizados;
        }

        $this->info("Procesadas: {$totalProcesados}");
        $this->info("Actualizadas: {$totalActualizados}");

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
            $company = Company::query()->where('slug', $slug)->where('status', 'active')->first();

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
