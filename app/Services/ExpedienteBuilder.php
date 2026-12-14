<?php

namespace App\Services;

use App\Models\CheckIn;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\LeaveRequest;
use Carbon\CarbonInterface;

class ExpedienteBuilder
{
    /**
     * Build the workday expediente for an employee inside a date range (inclusive).
     *
     * @return array<string, mixed>
     */
    public function build(Employee $employee, CarbonInterface $start, CarbonInterface $end): array
    {
        $from = $start->copy()->startOfDay();
        $to   = $end->copy()->endOfDay();

        $checkIns = CheckIn::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('fecha_dispositivo', [$from, $to])
            ->with(['device', 'effects', 'employee'])
            ->orderBy('fecha_dispositivo')
            ->get();

        $corrections = $checkIns->filter(fn (CheckIn $ci) => $ci->effects->isNotEmpty())->pluck('id', 'id');

        $correctionRequests = CorrectionRequest::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('created_at', [$from, $to])
            ->with(['effect', 'requester', 'approver', 'checkIn'])
            ->orderBy('created_at')
            ->get();

        $correcciones = $correctionRequests->map(fn (CorrectionRequest $request): array => [
            'requested_at'        => $request->created_at?->format('d/m/Y H:i') ?? '—',
            'resolved_at'         => $request->aprobado_at?->format('d/m/Y H:i') ?? '—',
            // `aprobado_at` se llena al aprobar Y al rechazar, asi que es la fecha de
            // resolucion de la solicitud, no solo la de aprobacion.
            'is_resuelto'         => $request->aprobado_at !== null,
            'resolved_label'      => $request->aprobado_at !== null
                ? $request->estado_label . ' el ' . $request->aprobado_at->format('d/m/Y H:i')
                : $request->estado_label,
            'actor'               => $request->approver?->name ?? $request->requester?->name ?? '—',
            // En una solicitud ya aplicada el "antes" es el snapshot historico real que
            // guardo la correccion. En una solicitud aun sin aplicar se muestra el valor
            // actual del registro, que es precisamente el que la solicitud propone cambiar.
            'tipo_anterior'       => $request->effect !== null
                ? ($request->effect->tipo_anterior ?? '—')
                : ($request->checkIn?->tipo ?? '—'),
            'tipo_nuevo'          => $request->tipo_propuesto,
            'fecha_hora_anterior' => $request->effect !== null
                ? ($request->effect->fecha_hora_anterior?->format('d/m/Y H:i') ?? '—')
                : ($request->checkIn?->fecha_dispositivo?->format('d/m/Y H:i') ?? '—'),
            'fecha_hora_nueva'    => $request->fecha_hora_propuesta?->format('d/m/Y H:i') ?? '—',
            'motivo'              => $request->motivo,
            'estado'              => $request->estado,
            'estado_label'        => $request->estado_label,
            'is_aprobado'         => $request->estado === 'aprobado',
        ])->all();

        // El apartado de incidencias muestra unicamente las incidencias ligadas a los
        // registros de jornada listados arriba, es decir las que apuntan con
        // `check_in_id` a alguno de los registros del periodo. Una incidencia sin
        // registro asociado (por ejemplo "registro_faltante", que existe justamente
        // porque el registro no esta) no pertenece a ningun registro mostrado y queda
        // fuera de este apartado por definicion.
        $incidents = Incident::query()
            ->whereIn('check_in_id', $checkIns->pluck('id'))
            ->with(['employee', 'checkIn', 'requester', 'approver'])
            ->orderBy('created_at')
            ->get();

        $incidencias = $incidents->map(fn (Incident $incident): array => [
            'id'             => $incident->id,
            'check_in_id'    => $incident->check_in_id,
            'check_in_at'    => $incident->checkIn?->fecha_dispositivo?->format('d/m/Y H:i') ?? '—',
            'check_in_tipo'  => $incident->checkIn !== null ? ucfirst((string) $incident->checkIn->tipo) : '—',
            'numero_empleado'=> $incident->employee?->numero_empleado ?? '—',
            'colaborador'    => $incident->employee?->nombre_completo ?? '—',
            'tipo'           => $incident->tipo,
            'tipo_label'     => $incident->tipo_label,
            'estado'         => $incident->estado,
            'estado_label'   => $incident->estado_label,
            'motivo'         => $incident->motivo,
            'requested_at'   => $incident->created_at?->format('d/m/Y H:i') ?? '—',
            'resolved_at'    => $incident->aprobado_at?->format('d/m/Y H:i') ?? '—',
            // `aprobado_at` se llena al aprobar Y al rechazar, asi que es la fecha de
            // resolucion de la incidencia, no solo la de aprobacion.
            'is_resuelto'    => $incident->aprobado_at !== null,
            'resolved_label' => $incident->aprobado_at !== null
                ? $incident->estado_label . ' el ' . $incident->aprobado_at->format('d/m/Y H:i')
                : $incident->estado_label,
            'actor'          => $incident->approver?->name ?? $incident->requester?->name ?? '—',
            'is_aprobado'    => $incident->estado === 'aprobado',
        ])->all();

        // Un registro de jornada puede tener mas de una incidencia ligada, asi que se
        // agrupan por `check_in_id` en lugar de indexarlas una a una: indexar por clave
        // descartaria silenciosamente todas menos la ultima.
        $incidenciasPorRegistro = $incidents->groupBy('check_in_id');

        $incidenciaDeRegistro = static function (CheckIn $checkIn) use ($incidenciasPorRegistro): array {
            $delRegistro = $incidenciasPorRegistro->get($checkIn->id);

            if ($delRegistro === null) {
                return ['incidencia' => 'Sin incidencia', 'has_incidencia' => false];
            }

            return [
                'incidencia'     => $delRegistro->pluck('tipo_label')->unique()->implode(', '),
                'has_incidencia' => true,
            ];
        };

        $byDate = $checkIns->groupBy(fn (CheckIn $c) => $c->fecha_dispositivo?->format('d/m/Y') ?? '?');

        $events = [];
        $totalOrdinaryMinutes = 0;

        foreach ($byDate as $date => $dayCheckIns) {
            $dayEvents = [];
            $entries   = $dayCheckIns->where('tipo', 'entrada')->values();
            $exits     = $dayCheckIns->where('tipo', 'salida')->values();

            foreach ($entries as $entry) {
                $dayEvents[] = [
                    'date'                => $date,
                    'time'                => $entry->fecha_dispositivo?->format('H:i:s') ?? '?',
                    'event'               => 'Entrada',
                    'origin'              => $entry->device?->modelo ?? $entry->checkin_type ?? '—',
                    'status'              => $corrections->has($entry->id) ? 'Corregido' : 'Original',
                    'is_original'         => ! $corrections->has($entry->id),
                    'clasificacion'       => $entry->clasificacion_horario_detalle,
                    'clasificacion_color' => self::clasificacionPillClass($entry->clasificacion_horario),
                    ...$incidenciaDeRegistro($entry),
                ];
            }

            foreach ($exits as $exit) {
                $dayEvents[] = [
                    'date'                => $date,
                    'time'                => $exit->fecha_dispositivo?->format('H:i:s') ?? '?',
                    'event'               => 'Salida',
                    'origin'              => $exit->device?->modelo ?? $exit->checkin_type ?? '—',
                    'status'              => $corrections->has($exit->id) ? 'Corregido' : 'Original',
                    'is_original'         => ! $corrections->has($exit->id),
                    'clasificacion'       => $exit->clasificacion_horario_detalle,
                    'clasificacion_color' => self::clasificacionPillClass($exit->clasificacion_horario),
                    ...$incidenciaDeRegistro($exit),
                ];
            }

            usort($dayEvents, fn (array $a, array $b) => strcmp($a['time'], $b['time']));
            $events = array_merge($events, $dayEvents);

            foreach ($entries as $i => $entry) {
                if (isset($exits[$i])) {
                    $diff = (int) $entry->fecha_dispositivo?->diffInMinutes($exits[$i]->fecha_dispositivo);
                    if ($diff > 0 && $diff < 720) {
                        $totalOrdinaryMinutes += $diff;
                    }
                }
            }
        }

        $ordinaryHours   = intdiv($totalOrdinaryMinutes, 60);
        $ordinaryMinutes = $totalOrdinaryMinutes % 60;

        // Vacaciones y ausencias: registros que se traslapan con el periodo consultado,
        // mas el saldo de vacaciones del ejercicio en curso (antiguedad menos disfrutadas).
        $leaveRequests = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereDate('fecha_inicio', '<=', $to)
            ->whereDate('fecha_fin', '>=', $from)
            ->orderBy('fecha_inicio')
            ->get()
            ->map(fn (LeaveRequest $leave): array => [
                'id'            => $leave->id,
                'tipo'          => $leave->tipo,
                'tipo_label'    => $leave->tipo_label,
                'fecha_inicio'  => $leave->fecha_inicio?->format('d/m/Y') ?? '—',
                'fecha_fin'     => $leave->fecha_fin?->format('d/m/Y') ?? '—',
                'dias'          => $leave->dias,
                'estatus'       => $leave->estatus,
                'estatus_label' => $leave->estatus_label,
                'nota'          => $leave->nota,
            ])->all();

        $vacationBalance = app(VacationBalance::class);
        $vacationYear    = (int) now()->year;
        $vacationSummary = [
            'year'     => $vacationYear,
            'entitled' => $vacationBalance->entitledDays($employee),
            'used'     => $vacationBalance->usedDays($employee, $vacationYear),
            'pending'  => $vacationBalance->pendingDays($employee, $vacationYear),
        ];

        return [
            'employee'          => $employee,
            'period'            => $from->format('d/m/Y') . ' — ' . $to->format('d/m/Y'),
            'start_date'        => $from->toDateString(),
            'end_date'          => $to->toDateString(),
            'events'            => $events,
            'corrections'       => $correcciones,
            'incidents'         => $incidencias,
            'leave_requests'    => $leaveRequests,
            'vacation_summary'  => $vacationSummary,
            'total'             => count($events),
            'summary'           => [
                'ordinary'  => "{$ordinaryHours}h {$ordinaryMinutes}m",
                'effective' => "{$ordinaryHours}h {$ordinaryMinutes}m",
                'overtime'  => '0h 0m',
            ],
            'corrections_count' => count($corrections),
            'incidents_count'   => count($incidencias),
            'folio'             => 'EXP-' . now()->format('Y') . '-' . str_pad((string) $employee->id, 5, '0', STR_PAD_LEFT),
            'generated_at'      => now()->format('d/m/Y H:i'),
            'generated_by'      => auth()->user()?->name ?? 'Sistema',
        ];
    }

    /**
     * Maps a stored schedule classification to a local pill modifier class.
     */
    private static function clasificacionPillClass(?string $clasificacion): ?string
    {
        return match ($clasificacion) {
            CheckIn::CLASIFICACION_A_TIEMPO => 'is-ok',
            CheckIn::CLASIFICACION_TARDE => 'is-danger',
            CheckIn::CLASIFICACION_SALIDA_TEMPRANA => 'is-warn',
            CheckIn::CLASIFICACION_TEMPRANO,
            CheckIn::CLASIFICACION_SALIDA_TARDE,
            CheckIn::CLASIFICACION_DESCANSO => 'is-info',
            default => null,
        };
    }
}
