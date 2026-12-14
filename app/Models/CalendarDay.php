<?php

namespace App\Models;

use App\Models\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CalendarDay extends TenantModel
{
    use HasFactory;

    public const TIPOS = [
        'laboral' => 'Día laboral',
        'descanso' => 'Descanso',
        'festivo' => 'Festivo',
        'vacaciones' => 'Vacaciones',
    ];

    protected $fillable = ['fecha', 'tipo', 'etiqueta'];

    protected $casts = ['fecha' => 'date'];

    /**
     * @return array<string, string>
     */
    public static function tipoLabels(): array
    {
        return self::TIPOS;
    }

    protected function tipoLabel(): Attribute
    {
        return Attribute::get(
            fn (): string => self::TIPOS[$this->tipo] ?? ucfirst((string) $this->tipo)
        );
    }
}
