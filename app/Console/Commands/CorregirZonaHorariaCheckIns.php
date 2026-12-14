<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CheckIn;
use App\Models\Company;
use App\Tenancy\TenantManager;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class CorregirZonaHorariaCheckIns extends Command
{
    protected $signature = 'checkins:corregir-zona-horaria
                            {--id=* : IDs de checadas a corregir (obligatorio al usar --apply)}
                            {--apply : Escribe los cambios; sin esta bandera solo muestra el plan}
                            {--tenant= : Slug de la cooperativa}
                            {--all-tenants : Ejecutar en todos los tenants activos}';

    protected $description = 'Corrige fecha_dispositivo y pending_checkin_datetime guardadas como reloj UTC sin convertir a la zona de la app';

    public function handle(TenantManager $tenants): int
    {
        $ids = array_values(array_unique(array_map('intval', (array) $this->option('id'))));
        $apply = (bool) $this->option('apply');

        $companies = $this->resolveCompanies();

        if ($companies === null) {
            return self::FAILURE;
        }

        if ($apply && $ids === []) {
            $this->error('Con --apply hay que indicar explicitamente los IDs (--id=1 --id=2 ...). No se escribio nada.');

            return self::FAILURE;
        }

        foreach ($companies as $company) {
            $tenants->runFor($company, function () use ($company, $ids, $apply): void {
                $this->procesarTenant($company, $ids, $apply);
            });
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<int>  $ids
     */
    private function procesarTenant(Company $company, array $ids, bool $apply): void
    {
        $query = CheckIn::query()->whereNotNull('fecha_dispositivo');

        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $checkIns = $query->orderBy('id')->get();

        if ($checkIns->isEmpty()) {
            $this->warn("[{$company->slug}] No se encontraron checadas que cumplan el criterio.");

            return;
        }

        $tz = (string) config('app.timezone');
        $filas = [];
        $idsConCambio = [];

        foreach ($checkIns as $checkIn) {
            $fechaActual = (string) $checkIn->getRawOriginal('fecha_dispositivo');
            $fechaNueva = $this->reinterpretarUtcComoLocal($fechaActual, $tz);

            $pendienteActual = $checkIn->getRawOriginal('pending_checkin_datetime');
            $pendienteNueva = $pendienteActual === null
                ? null
                : $this->reinterpretarUtcComoLocal((string) $pendienteActual, $tz);

            $hayCambio = $fechaNueva !== $fechaActual || $pendienteNueva !== $pendienteActual;

            if ($hayCambio) {
                $idsConCambio[] = $checkIn->id;
            }

            $filas[] = [
                $checkIn->id,
                $fechaActual,
                $fechaNueva,
                $pendienteActual ?? '—',
                $pendienteNueva ?? '—',
                $hayCambio ? 'si' : 'no',
            ];

            if ($apply && $hayCambio) {
                $checkIn->timestamps = false;
                $checkIn->fecha_dispositivo = $fechaNueva;

                if ($pendienteNueva !== null) {
                    $checkIn->pending_checkin_datetime = $pendienteNueva;
                }

                $checkIn->saveQuietly();
            }
        }

        $this->table(
            ['ID', 'fecha_dispositivo actual', 'fecha_dispositivo nueva', 'pending actual', 'pending nueva', 'cambia'],
            $filas,
        );

        $this->newLine();
        $this->info(
            "[{$company->slug}] ".($apply ? 'APLICADO' : 'SIMULACION (dry-run)')
            .' — filas con cambio: '.count($idsConCambio)." de {$checkIns->count()}"
        );

        if (! $apply) {
            $this->comment("[{$company->slug}] No se escribio nada en la base de datos.");

            if ($idsConCambio !== []) {
                $argumentos = implode(' ', array_map(fn (int $id): string => "--id={$id}", $idsConCambio));
                $this->comment('Para aplicarlo: php artisan checkins:corregir-zona-horaria --tenant='.$company->slug.' --apply '.$argumentos);
            }
        }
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

    private function reinterpretarUtcComoLocal(string $valor, string $tz): string
    {
        return Carbon::createFromFormat('Y-m-d H:i:s', $valor, 'UTC')
            ->setTimezone($tz)
            ->format('Y-m-d H:i:s');
    }
}
