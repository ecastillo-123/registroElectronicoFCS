<?php

namespace App\Models;

use App\Models\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends TenantModel
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'nombre',
        'marca',
        'modelo',
        'plataforma',
        'version_so',
        'app_version',
        'user_id',
        'ultima_conexion_at',
        'activo',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'ultima_conexion_at' => 'datetime',
    ];

    public function checkIns(): HasMany
    {
        return $this->hasMany(CheckIn::class);
    }
}
