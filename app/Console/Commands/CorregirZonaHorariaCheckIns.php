<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CheckIn;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CorregirZonaHorariaCheckIns extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'checkins:corregir-zona-horaria
                            {--id=* : IDs de checadas a corregir (obligatorio al usar --apply)}
                            {--apply : Escribe los cambios; sin esta bandera solo muestra el plan}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Corrige fecha_dispositivo y pending_checkin_datetime guardadas como reloj UTC sin convertir a la zona de la app';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $ids = array_values(array_unique(array_map('intval', (array) $this->option('id'))));
        $apply = (bool) $this->option('apply');

        if ($apply && $ids === []) {
            $this->error('Con --apply hay que indicar explicitamente los IDs (--id=1 --id=2 ...). No se escribio nada.');

            return self::FAILURE;
        }

        $query = CheckIn::query()->whereNotNull('fecha_dispositivo');

        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $checkIns = $query->orderBy('id')->get();

        if ($checkIns->isEmpty()) {
            $this->warn('No se encontraron checadas que cumplan el criterio.');

            return self::SUCCESS;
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
                // Solo se tocan las dos columnas de fecha; no se altera updated_at
                // ni se disparan observers, para no generar cambios laterales.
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
            ($apply ? 'APLICADO' : 'SIMULACION (dry-run)')
            . " — filas con cambio: " . count($idsConCambio) . " de {$checkIns->count()}"
        );

        if (! $apply) {
            $this->comment('No se escribio nada en la base de datos.');

            if ($idsConCambio !== []) {
                $argumentos = implode(' ', array_map(fn (int $id): string => "--id={$id}", $idsConCambio));
                $this->comment('Para aplicarlo: php artisan checkins:corregir-zona-horaria --apply ' . $argumentos);
            }
        }

        return self::SUCCESS;
    }

    /**
     * El valor almacenado es un reloj UTC que nunca se convirtio. Se reinterpreta
     * como UTC y se pasa a la zona horaria de la aplicacion.
     */
    private function reinterpretarUtcComoLocal(string $valor, string $tz): string
    {
        return Carbon::createFromFormat('Y-m-d H:i:s', $valor, 'UTC')
            ->setTimezone($tz)
            ->format('Y-m-d H:i:s');
    }
}
