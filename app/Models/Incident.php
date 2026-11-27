<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Incident extends Model
{
    use HasFactory;

    public const TIPOS = [
        'retardo' => 'Retardo',
        'inasistencia' => 'Inasistencia',
        'permiso' => 'Permiso',
        'falla_dispositivo' => 'Falla de dispositivo',
        'registro_faltante' => 'Registro faltante',
        'vacaciones' => 'Vacaciones',
        'descanso' => 'Descanso',
        'otro' => 'Otro',
    ];

    public const ESTADOS = [
        'borrador' => 'Borrador',
        'pendiente' => 'Pendiente',
        'aprobado' => 'Aprobado',
        'rechazado' => 'Rechazado',
        'cancelado' => 'Cancelado',
    ];

    protected $fillable = ['employee_id', 'check_in_id', 'tipo', 'estado', 'motivo', 'solicitado_por', 'aprobado_por', 'aprobado_at'];
    protected $casts = ['aprobado_at' => 'datetime'];

    public function getTipoLabelAttribute(): string
    {
        return self::TIPOS[$this->tipo] ?? ucfirst((string) $this->tipo);
    }

    public function getEstadoLabelAttribute(): string
    {
        return self::ESTADOS[$this->estado] ?? ucfirst((string) $this->estado);
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function checkIn(): BelongsTo { return $this->belongsTo(CheckIn::class); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'solicitado_por'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'aprobado_por'); }
    public function evidences(): MorphMany { return $this->morphMany(Evidence::class, 'evidenciable'); }
}
