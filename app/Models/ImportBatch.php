<?php

namespace App\Models;

use App\Models\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ImportBatch extends TenantModel
{
    use HasFactory;

    protected $fillable = ['nombre_archivo', 'sha256', 'total_filas', 'filas_aceptadas', 'filas_rechazadas', 'estado', 'errores', 'subido_por'];

    protected $casts = ['errores' => 'array'];
}
