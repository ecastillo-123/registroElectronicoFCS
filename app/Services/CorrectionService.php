<?php

namespace App\Services;

use App\Models\AttendanceCorrectionEffect;
use App\Models\CorrectionAction;
use App\Models\CorrectionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CorrectionService
{
    /**
     * Resolve a correction request. On approval the original check-in is updated
     * in place (tipo and fecha_dispositivo) and the previous values are snapshotted
     * on the correction effect so the change history can be shown later.
     */
    public function resolver(CorrectionRequest $correction, ?User $actor, bool $aprobar, ?string $nota = null): CorrectionRequest
    {
        $actorId = $actor?->id;
        $oldStatus = $correction->estado;
        $newStatus = $aprobar ? 'aprobado' : 'rechazado';

        DB::transaction(function () use ($correction, $actorId, $aprobar, $nota, $oldStatus, $newStatus): void {
            AuditService::withoutGenericEvents(function () use ($correction, $actorId, $newStatus): void {
                $correction->update([
                    'estado' => $newStatus,
                    'aprobado_por' => $actorId,
                    'aprobado_at' => now(),
                ]);
            });

            CorrectionAction::create([
                'correction_request_id' => $correction->id,
                'accion' => $newStatus,
                'actor_user_id' => $actorId,
                'estado_anterior' => $oldStatus,
                'estado_nuevo' => $newStatus,
                'nota' => $nota,
            ]);

            if ($aprobar) {
                $this->aplicarAlRegistro($correction);
            }

            AuditService::append('status_changed', 'CorrectionRequest', $correction->id, [
                'previous' => ['estado' => $oldStatus],
                'current' => ['estado' => $newStatus],
                'reason' => $nota,
            ]);
        });

        return $correction->fresh(['effect', 'actions']);
    }

    /**
     * Apply the approved correction to the original check-in and record what changed.
     */
    private function aplicarAlRegistro(CorrectionRequest $correction): void
    {
        $checkIn = $correction->checkIn()->lockForUpdate()->firstOrFail();

        $tipoAnterior = $checkIn->tipo;
        $fechaAnterior = $checkIn->fecha_dispositivo;

        $checkIn->tipo = $correction->tipo_propuesto;
        $checkIn->fecha_dispositivo = $correction->fecha_hora_propuesta;
        $checkIn->clasificacion_horario = ClasificadorHorario::clasificar(
            $checkIn->employee,
            $checkIn->fecha_dispositivo,
            $checkIn->tipo,
        );
        $checkIn->save();

        // attendance_correction_effects tiene indice unico por correction_request_id:
        // una solicitud puede tener a lo sumo un efecto. Si ya existe (por ejemplo una
        // aprobacion previa que se devolvio a pendiente) se actualiza en lugar de
        // insertar otro, que violaria la restriccion.
        AttendanceCorrectionEffect::updateOrCreate(
            ['correction_request_id' => $correction->id],
            [
                'check_in_id' => $checkIn->id,
                'tipo' => $checkIn->tipo,
                'fecha_hora' => $checkIn->fecha_dispositivo,
                'tipo_anterior' => $tipoAnterior,
                'fecha_hora_anterior' => $fechaAnterior,
            ],
        );
    }
}
