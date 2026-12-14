<?php

namespace App\Models;

use App\Models\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Alert extends TenantModel
{
    use HasFactory;

    protected $fillable = ['severidad', 'tipo', 'titulo', 'mensaje', 'entidad_tipo', 'entidad_id', 'resuelta_at'];

    protected $casts = ['resuelta_at' => 'datetime'];
}
