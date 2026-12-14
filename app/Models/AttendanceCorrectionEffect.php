<?php

namespace App\Models;

use App\Models\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceCorrectionEffect extends TenantModel
{
    use HasFactory;

    protected $fillable = ['correction_request_id', 'check_in_id', 'tipo', 'fecha_hora', 'tipo_anterior', 'fecha_hora_anterior'];

    protected $casts = ['fecha_hora' => 'datetime', 'fecha_hora_anterior' => 'datetime'];

    public function correctionRequest(): BelongsTo
    {
        return $this->belongsTo(CorrectionRequest::class);
    }

    public function checkIn(): BelongsTo
    {
        return $this->belongsTo(CheckIn::class);
    }
}
