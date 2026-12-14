<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CalendarDay extends Model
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
