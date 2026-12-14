<?php

namespace App\Models;

use App\Models\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AuditEvent extends TenantModel
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['tipo_evento', 'tipo_entidad', 'entidad_id', 'actor_id', 'ocurrido_at', 'ip', 'user_agent', 'anterior', 'actual', 'motivo', 'hash', 'hash_anterior'];

    protected $casts = ['ocurrido_at' => 'datetime', 'anterior' => 'array', 'actual' => 'array'];
}
