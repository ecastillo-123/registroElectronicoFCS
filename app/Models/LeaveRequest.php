<?php

namespace App\Models;

use App\Models\Tenancy\TenantModel;
use App\Services\WorkingDayCounter;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends TenantModel
{
    public const TIPOS = [
        'vacaciones' => 'Vacaciones',
        'permiso_con_goce' => 'Permiso con Goce de Sueldo',
        'permiso_sin_goce' => 'Permiso Sin Goce de Sueldo',
        'incapacidad_maternidad' => 'Incapacidad por Maternidad',
        'incapacidad_general' => 'Incapacidad General',
        'incapacidad_riesgo_trabajo' => 'Incapacidad por Riesgo de Trabajo',
        'permiso_paternidad' => 'Permiso por Paternidad',
    ];

    public const ESTATUS = [
        'autorizado' => 'Autorizado',
        'pendiente' => 'Pendiente',
        'rechazado' => 'Rechazado',
    ];

    protected $fillable = ['employee_id', 'tipo', 'fecha_inicio', 'fecha_fin', 'dias', 'estatus', 'nota'];

    protected $casts = [
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'dias' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function getTipoLabelAttribute(): string
    {
        return self::TIPOS[$this->tipo] ?? ucfirst((string) $this->tipo);
    }

    public function getEstatusLabelAttribute(): string
    {
        return self::ESTATUS[$this->estatus] ?? ucfirst((string) $this->estatus);
    }

    protected static function booted(): void
    {
        static::saving(function (LeaveRequest $leave): void {
            if ($leave->fecha_inicio && $leave->fecha_fin) {
                $leave->dias = WorkingDayCounter::count($leave->fecha_inicio, $leave->fecha_fin);
            }
        });
    }
}
