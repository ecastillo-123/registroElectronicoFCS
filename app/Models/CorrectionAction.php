<?php

namespace App\Models;

use App\Models\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CorrectionAction extends TenantModel
{
    use HasFactory;

    protected $fillable = ['correction_request_id', 'accion', 'actor_user_id', 'estado_anterior', 'estado_nuevo', 'nota'];

    public function correctionRequest(): BelongsTo
    {
        return $this->belongsTo(CorrectionRequest::class);
    }
}
