<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\CheckIn;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkdayCalculation;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Builds read-only evidence reports for the admin panel.
 *
 * Every public builder returns the same shape so the Excel, PDF and print
 * renderers can stay generic:
 *
 *   [
 *     'tipo'        => string,
 *     'titulo'      => string,
 *     'periodo'     => string,
 *     'colaborador' => ?string,
 *     'resumen'     => list<array{label: string, value: string|int}>,
 *     'columnas'    => list<array{key: string, label: string}>,
 *     'filas'       => list<array<string, string|int|null>>,
 *   ]
 */
class ReportBuilder
{
    public const TIPOS = [
        'asistencia' => 'Reporte de Asistencia',
        'horas_extra' => 'Horas Extras',
        'incidencias' => 'Incidencias',
        'correcciones' => 'Correcciones',
        'vacaciones' => 'Vacaciones y Ausencias',
        'trazabilidad' => 'Trazabilidad por Trabajador',
        'bitacora' => 'Bitácora de Cambios',
    ];

    /**
     * Report types the given user is allowed to generate.
     *
     * @return array<string, string>
     */
    public static function tiposDisponibles(?User $user): array
    {
        $tipos = self::TIPOS;

        if (! ($user?->can('ver_auditoria') ?? false)) {
            unset($tipos['bitacora']);
        }

        return $tipos;
    }

    /**
     * @return array<string, mixed>
     */
    public function build(string $tipo, CarbonInterface $desde, CarbonInterface $hasta, ?int $employeeId = null, ?User $user = null): array
    {
        return match ($tipo) {
            'asistencia' => $this->asistencia($desde, $hasta, $employeeId, $user),
            'horas_extra' => $this->horasExtra($desde, $hasta, $employeeId),
            'incidencias' => $this->incidencias($desde, $hasta, $employeeId),
            'correcciones' => $this->correcciones($desde, $hasta, $employeeId),
            'vacaciones' => $this->vacaciones($desde, $hasta, $employeeId),
            'trazabilidad' => $this->trazabilidad($desde, $hasta, $employeeId),
            'bitacora' => $this->bitacora($desde, $hasta),
            default => throw new \InvalidArgumentException("Tipo de reporte desconocido: {$tipo}"),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function asistencia(CarbonInterface $desde, CarbonInterface $hasta, ?int $employeeId, ?User $user): array
    {
        $query = CheckIn::query()
            ->with(['employee', 'workCenter', 'device'])
            ->whereRaw('COALESCE(fecha_dispositivo, created_at) BETWEEN ? AND ?', [
                $desde->copy()->startOfDay()->toDateTimeString(),
                $hasta->copy()->endOfDay()->toDateTimeString(),
            ])
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId));

        if ($user) {
            $query->visibleTo($user);
        }

        $records = $query->orderByRaw('COALESCE(fecha_dispositivo, created_at)')->get();

        $filas = $records->map(fn (CheckIn $checkIn): array => [
            'fecha' => ($checkIn->fecha_dispositivo ?? $checkIn->created_at)?->format('d/m/Y') ?? '—',
            'hora' => ($checkIn->fecha_dispositivo ?? $checkIn->created_at)?->format('H:i:s') ?? '—',
            'tipo' => ucfirst((string) $checkIn->tipo),
            'numero_empleado' => $checkIn->employee?->numero_empleado ?? '—',
            'colaborador' => $checkIn->employee?->nombre_completo ?? '—',
            'centro' => $checkIn->workCenter?->nombre ?? '—',
            'dentro_rango' => $checkIn->dentro_rango ? 'Dentro' : 'Fuera',
            'distancia' => $checkIn->distancia_metros !== null ? number_format((float) $checkIn->distancia_metros, 0).' m' : '—',
            'estatus' => $checkIn->estado_label,
        ])->all();

        return $this->reporte('asistencia', $desde, $hasta, $employeeId, [
            ['label' => 'Registros', 'value' => $records->count()],
            ['label' => 'Entradas', 'value' => $records->where('tipo', CheckIn::TIPO_ENTRADA)->count()],
            ['label' => 'Salidas', 'value' => $records->where('tipo', CheckIn::TIPO_SALIDA)->count()],
            ['label' => 'Pendientes', 'value' => $records->whereNull('validado')->count()],
        ], [
            ['key' => 'fecha', 'label' => 'Fecha'],
            ['key' => 'hora', 'label' => 'Hora'],
            ['key' => 'tipo', 'label' => 'Tipo'],
            ['key' => 'numero_empleado', 'label' => 'No. colaborador'],
            ['key' => 'colaborador', 'label' => 'Colaborador'],
            ['key' => 'centro', 'label' => 'Centro de trabajo'],
            ['key' => 'dentro_rango', 'label' => 'Dentro del área'],
            ['key' => 'distancia', 'label' => 'Distancia'],
            ['key' => 'estatus', 'label' => 'Estatus'],
        ], $filas);
    }

    /**
     * @return array<string, mixed>
     */
    private function horasExtra(CarbonInterface $desde, CarbonInterface $hasta, ?int $employeeId): array
    {
        $records = WorkdayCalculation::query()
            ->with('employee')
            ->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->where('minutos_extra', '>', 0)
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))
            ->orderBy('fecha')
            ->orderBy('employee_id')
            ->get();

        $filas = $records->map(fn (WorkdayCalculation $calc): array => [
            'fecha' => $calc->fecha?->format('d/m/Y') ?? '—',
            'numero_empleado' => $calc->employee?->numero_empleado ?? '—',
            'colaborador' => $calc->employee?->nombre_completo ?? '—',
            'trabajados' => $this->horas($calc->minutos_trabajados),
            'ordinarios' => $this->horas($calc->minutos_ordinarios),
            'extra' => $this->horas($calc->minutos_extra),
            'estado' => ucfirst((string) $calc->estado),
        ])->all();

        return $this->reporte('horas_extra', $desde, $hasta, $employeeId, [
            ['label' => 'Registros con extra', 'value' => $records->count()],
            ['label' => 'Horas extra', 'value' => $this->horas($records->sum('minutos_extra'))],
        ], [
            ['key' => 'fecha', 'label' => 'Fecha'],
            ['key' => 'numero_empleado', 'label' => 'No. colaborador'],
            ['key' => 'colaborador', 'label' => 'Colaborador'],
            ['key' => 'trabajados', 'label' => 'Horas trabajadas'],
            ['key' => 'ordinarios', 'label' => 'Horas ordinarias'],
            ['key' => 'extra', 'label' => 'Horas extra'],
            ['key' => 'estado', 'label' => 'Estado'],
        ], $filas);
    }

    /**
     * @return array<string, mixed>
     */
    private function incidencias(CarbonInterface $desde, CarbonInterface $hasta, ?int $employeeId): array
    {
        $records = Incident::query()
            ->with(['employee', 'checkIn'])
            ->whereBetween('created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))
            ->orderBy('created_at')
            ->get();

        $resolver = app(EmployeeResolver::class);
        $approvers = $resolver->usersByIds($records->pluck('aprobado_por')->filter()->all());

        $filas = $records->map(fn (Incident $incident): array => [
            'fecha' => $incident->created_at?->format('d/m/Y H:i') ?? '—',
            'colaborador' => $incident->employee?->nombre_completo ?? '—',
            'tipo' => $incident->tipo_label,
            'estado' => $incident->estado_label,
            'motivo' => $incident->motivo ?? '—',
            'registro' => $incident->check_in_id ? '#'.$incident->check_in_id : '—',
            'aprobado_por' => $approvers->get($incident->aprobado_por)?->name ?? '—',
            'resolucion' => $incident->aprobado_at?->format('d/m/Y H:i') ?? '—',
        ])->all();

        return $this->reporte('incidencias', $desde, $hasta, $employeeId, [
            ['label' => 'Incidencias', 'value' => $records->count()],
            ['label' => 'Pendientes', 'value' => $records->where('estado', 'pendiente')->count()],
            ['label' => 'Aprobadas', 'value' => $records->where('estado', 'aprobado')->count()],
            ['label' => 'Rechazadas', 'value' => $records->where('estado', 'rechazado')->count()],
        ], [
            ['key' => 'fecha', 'label' => 'Fecha'],
            ['key' => 'colaborador', 'label' => 'Colaborador'],
            ['key' => 'tipo', 'label' => 'Tipo'],
            ['key' => 'estado', 'label' => 'Estado'],
            ['key' => 'motivo', 'label' => 'Motivo'],
            ['key' => 'registro', 'label' => 'Registro'],
            ['key' => 'aprobado_por', 'label' => 'Aprobado por'],
            ['key' => 'resolucion', 'label' => 'Resolución'],
        ], $filas);
    }

    /**
     * @return array<string, mixed>
     */
    private function correcciones(CarbonInterface $desde, CarbonInterface $hasta, ?int $employeeId): array
    {
        $records = CorrectionRequest::query()
            ->with(['employee', 'checkIn', 'effect'])
            ->whereBetween('created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))
            ->orderBy('created_at')
            ->get();

        $resolver = app(EmployeeResolver::class);
        $approvers = $resolver->usersByIds($records->pluck('aprobado_por')->filter()->all());

        $filas = $records->map(fn (CorrectionRequest $correction): array => [
            'solicitada' => $correction->created_at?->format('d/m/Y H:i') ?? '—',
            'colaborador' => $correction->employee?->nombre_completo ?? '—',
            'registro' => $correction->check_in_id ? '#'.$correction->check_in_id : '—',
            'tipo_propuesto' => ucfirst((string) $correction->tipo_propuesto),
            'fecha_propuesta' => $correction->fecha_hora_propuesta?->format('d/m/Y H:i') ?? '—',
            'estado' => $correction->estado_label,
            'motivo' => $correction->motivo ?? '—',
            'aprobado_por' => $approvers->get($correction->aprobado_por)?->name ?? '—',
            'resolucion' => $correction->aprobado_at?->format('d/m/Y H:i') ?? '—',
        ])->all();

        return $this->reporte('correcciones', $desde, $hasta, $employeeId, [
            ['label' => 'Solicitudes', 'value' => $records->count()],
            ['label' => 'Aprobadas', 'value' => $records->where('estado', 'aprobado')->count()],
            ['label' => 'Pendientes', 'value' => $records->where('estado', 'pendiente')->count()],
            ['label' => 'Rechazadas', 'value' => $records->where('estado', 'rechazado')->count()],
        ], [
            ['key' => 'solicitada', 'label' => 'Solicitada'],
            ['key' => 'colaborador', 'label' => 'Colaborador'],
            ['key' => 'registro', 'label' => 'Registro'],
            ['key' => 'tipo_propuesto', 'label' => 'Tipo propuesto'],
            ['key' => 'fecha_propuesta', 'label' => 'Fecha/hora propuesta'],
            ['key' => 'estado', 'label' => 'Estado'],
            ['key' => 'motivo', 'label' => 'Motivo'],
            ['key' => 'aprobado_por', 'label' => 'Aprobado por'],
            ['key' => 'resolucion', 'label' => 'Resolución'],
        ], $filas);
    }

    /**
     * @return array<string, mixed>
     */
    private function vacaciones(CarbonInterface $desde, CarbonInterface $hasta, ?int $employeeId): array
    {
        $records = LeaveRequest::query()
            ->with('employee')
            ->whereDate('fecha_inicio', '<=', $hasta->toDateString())
            ->whereDate('fecha_fin', '>=', $desde->toDateString())
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))
            ->orderBy('fecha_inicio')
            ->get();

        $filas = $records->map(fn (LeaveRequest $leave): array => [
            'numero_empleado' => $leave->employee?->numero_empleado ?? '—',
            'colaborador' => $leave->employee?->nombre_completo ?? '—',
            'tipo' => $leave->tipo_label,
            'inicio' => $leave->fecha_inicio?->format('d/m/Y') ?? '—',
            'fin' => $leave->fecha_fin?->format('d/m/Y') ?? '—',
            'dias' => $leave->dias ?? 0,
            'estatus' => $leave->estatus_label,
            'nota' => $leave->nota ?? '—',
        ])->all();

        return $this->reporte('vacaciones', $desde, $hasta, $employeeId, [
            ['label' => 'Solicitudes', 'value' => $records->count()],
            ['label' => 'Días', 'value' => (int) $records->sum('dias')],
            ['label' => 'Autorizadas', 'value' => $records->where('estatus', 'autorizado')->count()],
            ['label' => 'Pendientes', 'value' => $records->where('estatus', 'pendiente')->count()],
        ], [
            ['key' => 'numero_empleado', 'label' => 'No. colaborador'],
            ['key' => 'colaborador', 'label' => 'Colaborador'],
            ['key' => 'tipo', 'label' => 'Tipo'],
            ['key' => 'inicio', 'label' => 'Inicio'],
            ['key' => 'fin', 'label' => 'Fin'],
            ['key' => 'dias', 'label' => 'Días'],
            ['key' => 'estatus', 'label' => 'Estatus'],
            ['key' => 'nota', 'label' => 'Nota'],
        ], $filas);
    }

    /**
     * @return array<string, mixed>
     */
    private function trazabilidad(CarbonInterface $desde, CarbonInterface $hasta, ?int $employeeId): array
    {
        $employee = $employeeId ? Employee::find($employeeId) : null;

        if (! $employee) {
            return $this->reporte('trazabilidad', $desde, $hasta, $employeeId, [], [
                ['key' => 'fecha', 'label' => 'Fecha'],
                ['key' => 'evento', 'label' => 'Evento'],
                ['key' => 'detalle', 'label' => 'Detalle'],
                ['key' => 'actor', 'label' => 'Actor'],
                ['key' => 'estado', 'label' => 'Estado'],
            ], []);
        }

        $eventos = collect();
        $resolver = app(EmployeeResolver::class);

        $checkIns = CheckIn::query()
            ->where('employee_id', $employee->id)
            ->whereRaw('COALESCE(fecha_dispositivo, created_at) BETWEEN ? AND ?', [
                $desde->copy()->startOfDay()->toDateTimeString(),
                $hasta->copy()->endOfDay()->toDateTimeString(),
            ])
            ->get();

        foreach ($checkIns as $checkIn) {
            $eventos->push([
                'ts' => $checkIn->fecha_dispositivo ?? $checkIn->created_at,
                'fecha' => ($checkIn->fecha_dispositivo ?? $checkIn->created_at)?->format('d/m/Y H:i') ?? '—',
                'evento' => 'Registro de jornada',
                'detalle' => ucfirst((string) $checkIn->tipo).' · '.$checkIn->dentro_rango_label.' del área · #'.$checkIn->id,
                'actor' => $resolver->userById($checkIn->user_id)?->email ?? '—',
                'estado' => $checkIn->estado_label,
            ]);
        }

        $corrections = CorrectionRequest::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->get();

        foreach ($corrections as $correction) {
            $eventos->push([
                'ts' => $correction->created_at,
                'fecha' => $correction->created_at?->format('d/m/Y H:i') ?? '—',
                'evento' => 'Solicitud de corrección',
                'detalle' => 'Propuesta: '.ucfirst((string) $correction->tipo_propuesto).' · '.($correction->motivo ?? 'Sin motivo').' · #'.$correction->id,
                'actor' => $resolver->userById($correction->aprobado_por)?->name ?? $resolver->userById($correction->solicitado_por)?->name ?? '—',
                'estado' => $correction->estado_label,
            ]);
        }

        $incidents = Incident::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->get();

        foreach ($incidents as $incident) {
            $eventos->push([
                'ts' => $incident->created_at,
                'fecha' => $incident->created_at?->format('d/m/Y H:i') ?? '—',
                'evento' => 'Incidencia',
                'detalle' => $incident->tipo_label.' · '.($incident->motivo ?? 'Sin motivo').' · #'.$incident->id,
                'actor' => $resolver->userById($incident->aprobado_por)?->name ?? $resolver->userById($incident->solicitado_por)?->name ?? '—',
                'estado' => $incident->estado_label,
            ]);
        }

        $leaves = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereDate('fecha_inicio', '<=', $hasta->toDateString())
            ->whereDate('fecha_fin', '>=', $desde->toDateString())
            ->get();

        foreach ($leaves as $leave) {
            $eventos->push([
                'ts' => $leave->fecha_inicio,
                'fecha' => $leave->fecha_inicio?->format('d/m/Y') ?? '—',
                'evento' => 'Ausencia',
                'detalle' => $leave->tipo_label.' · '.($leave->fecha_inicio?->format('d/m/Y') ?? '—').' a '.($leave->fecha_fin?->format('d/m/Y') ?? '—').' · '.$leave->dias.' día(s)',
                'actor' => '—',
                'estado' => $leave->estatus_label,
            ]);
        }

        $filas = $eventos
            ->sortBy(fn (array $evento) => $evento['ts']?->timestamp ?? 0)
            ->map(function (array $evento): array {
                unset($evento['ts']);

                return $evento;
            })
            ->values()
            ->all();

        return $this->reporte('trazabilidad', $desde, $hasta, $employeeId, [
            ['label' => 'Eventos', 'value' => count($filas)],
            ['label' => 'Registros', 'value' => $checkIns->count()],
            ['label' => 'Correcciones', 'value' => $corrections->count()],
            ['label' => 'Incidencias', 'value' => $incidents->count()],
            ['label' => 'Ausencias', 'value' => $leaves->count()],
        ], [
            ['key' => 'fecha', 'label' => 'Fecha'],
            ['key' => 'evento', 'label' => 'Evento'],
            ['key' => 'detalle', 'label' => 'Detalle'],
            ['key' => 'actor', 'label' => 'Actor'],
            ['key' => 'estado', 'label' => 'Estado'],
        ], $filas);
    }

    /**
     * @return array<string, mixed>
     */
    private function bitacora(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $records = AuditEvent::query()
            ->whereBetween('ocurrido_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->orderBy('ocurrido_at')
            ->get();

        $resolver = app(EmployeeResolver::class);
        $actors = $resolver->usersByIds($records->pluck('actor_id')->filter()->all());

        $filas = $records->map(fn (AuditEvent $event): array => [
            'fecha' => $event->ocurrido_at?->format('d/m/Y H:i:s') ?? '—',
            'evento' => $event->tipo_evento,
            'entidad' => $event->tipo_entidad,
            'entidad_id' => $event->entidad_id,
            'actor' => $actors->get($event->actor_id)?->name ?? 'Sistema',
            'motivo' => $event->motivo ?? '—',
            'ip' => $event->ip ?? '—',
            'cambios' => $this->resumenCambios($event),
        ])->all();

        return $this->reporte('bitacora', $desde, $hasta, null, [
            ['label' => 'Eventos', 'value' => $records->count()],
            ['label' => 'Tipos', 'value' => $records->pluck('tipo_evento')->unique()->count()],
        ], [
            ['key' => 'fecha', 'label' => 'Fecha'],
            ['key' => 'evento', 'label' => 'Evento'],
            ['key' => 'entidad', 'label' => 'Entidad'],
            ['key' => 'entidad_id', 'label' => 'ID'],
            ['key' => 'actor', 'label' => 'Usuario'],
            ['key' => 'motivo', 'label' => 'Motivo'],
            ['key' => 'ip', 'label' => 'IP'],
            ['key' => 'cambios', 'label' => 'Cambios'],
        ], $filas);
    }

    /**
     * @param  list<array{label: string, value: string|int}>  $resumen
     * @param  list<array{key: string, label: string}>  $columnas
     * @param  list<array<string, mixed>>  $filas
     * @return array<string, mixed>
     */
    private function reporte(string $tipo, CarbonInterface $desde, CarbonInterface $hasta, ?int $employeeId, array $resumen, array $columnas, array $filas): array
    {
        $colaborador = $employeeId ? Employee::find($employeeId) : null;

        return [
            'tipo' => $tipo,
            'titulo' => self::TIPOS[$tipo] ?? $tipo,
            'periodo' => strtoupper($desde->copy()->locale('es')->translatedFormat('d/m/Y')).' — '.strtoupper($hasta->copy()->locale('es')->translatedFormat('d/m/Y')),
            'colaborador' => $colaborador
                ? trim("{$colaborador->numero_empleado} — {$colaborador->nombre_completo}")
                : null,
            'resumen' => $resumen,
            'columnas' => $columnas,
            'filas' => $filas,
        ];
    }

    private function horas(int|float|null $minutos): string
    {
        return number_format(((int) $minutos) / 60, 2);
    }

    private function resumenCambios(AuditEvent $event): string
    {
        $payload = $event->actual ?? $event->anterior;

        if (blank($payload)) {
            return '—';
        }

        return Str::limit((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 180);
    }
}
