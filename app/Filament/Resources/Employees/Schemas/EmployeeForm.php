<?php

namespace App\Filament\Resources\Employees\Schemas;

use App\Filament\Forms\Components\StateField;
use App\Services\EmployeeSchedule;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class EmployeeForm
{
    public const SEX_OPTIONS = [
        'hombre' => 'Hombre',
        'mujer' => 'Mujer',
    ];

    public const ZONA_SALARIAL_OPTIONS = [
        'salario_minimo_general' => 'Salario mínimo general',
        'frontera_norte' => 'Frontera Norte',
    ];

    public const EDAD_CONDICION_OPTIONS = [
        'menor_18' => 'Menor de 18 años',
        'mayor_18' => 'Mayor de 18 años',
    ];

    public const ESTADO_GESTACION_OPTIONS = [
        'aplica' => 'Aplica',
        'no_aplica' => 'No aplica',
    ];

    public const TIPO_LICENCIA_OPTIONS = [
        'parto_6_6' => 'Parto 6+6 semanas',
        'bebe_hospitalario_discapacidad' => 'Bebé con atención hospitalaria o discapacidad (2 semanas adicionales con cert. médico)',
        'complicaciones_imposibilidad' => 'Complicaciones o imposibilidad médica (50 % salario, hasta por 60 días)',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                StateField::make('numero_empleado')
                    ->required()
                    ->rules(['max:50'])
                    ->unique(ignoreRecord: true),
                StateField::make('nombre')
                    ->required()
                    ->rules(['max:255']),
                StateField::make('apellido_paterno')
                    ->required()
                    ->rules(['max:255']),
                StateField::make('apellido_materno')
                    ->nullable()
                    ->rules(['max:255']),
                StateField::make('rfc')
                    ->nullable()
                    ->rules(['max:13']),
                StateField::make('curp')
                    ->nullable()
                    ->rules(['max:18']),
                StateField::make('sexo')
                    ->nullable()
                    ->rules([Rule::in(array_keys(self::SEX_OPTIONS))]),
                StateField::make('telefono')
                    ->nullable()
                    ->rules(['max:50']),
                StateField::make('email')
                    ->nullable()
                    ->rules(['email', 'max:255']),
                StateField::make('work_center_id')
                    ->nullable()
                    ->rules(['integer', 'exists:work_centers,id']),
                StateField::make('area')
                    ->nullable()
                    ->rules(['max:150']),
                StateField::make('departamento')
                    ->nullable()
                    ->rules(['max:150']),
                StateField::make('puesto')
                    ->nullable()
                    ->rules(['max:150']),
                StateField::make('fecha_ingreso')
                    ->nullable()
                    ->rules(['date']),
                StateField::make('salario_diario')
                    ->nullable()
                    ->rules(['numeric', 'min:0']),
                StateField::make('zona_salarial')
                    ->nullable()
                    ->rules([Rule::in(array_keys(self::ZONA_SALARIAL_OPTIONS))]),
                StateField::make('edad_condicion')
                    ->nullable()
                    ->rules([Rule::in(array_keys(self::EDAD_CONDICION_OPTIONS))]),
                StateField::make('jornada_pactada')
                    ->nullable()
                    ->rules([Rule::in(array_keys(EmployeeSchedule::JORNADAS))]),
                StateField::make('horario_pactado')
                    ->default(fn (): array => EmployeeSchedule::default())
                    ->rules(['array']),
                StateField::make('estado_gestacion')
                    ->nullable()
                    ->rules([Rule::in(array_keys(self::ESTADO_GESTACION_OPTIONS))]),
                StateField::make('fecha_probable_parto')
                    ->nullable()
                    ->rules(['date']),
                StateField::make('fecha_real_parto')
                    ->nullable()
                    ->rules(['date']),
                StateField::make('semanas_prenatales_transferidas')
                    ->nullable()
                    ->rules(['integer', 'min:0', 'max:4']),
                StateField::make('tipo_licencia')
                    ->nullable()
                    ->rules([Rule::in(array_keys(self::TIPO_LICENCIA_OPTIONS))]),
                StateField::make('fecha_lactancia')
                    ->nullable()
                    ->rules(['date']),
                StateField::make('fecha_adopcion')
                    ->nullable()
                    ->rules(['date']),
                StateField::make('peligro_salud')
                    ->nullable()
                    ->rules(['boolean']),
                StateField::make('fecha_permiso_paternidad')
                    ->nullable()
                    ->rules(['date']),
                View::make('filament.resources.employees.sheet')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Normalize the dynamic schedule and conditionally clear fields that do
     * not apply to the selected sex.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeData(array $data): array
    {
        $data['horario_pactado'] = EmployeeSchedule::normalize($data['horario_pactado'] ?? null);
        $data['peligro_salud'] = (bool) ($data['peligro_salud'] ?? false);

        $nullableDates = [
            'fecha_ingreso',
            'fecha_probable_parto',
            'fecha_real_parto',
            'fecha_lactancia',
            'fecha_adopcion',
            'fecha_permiso_paternidad',
        ];

        foreach ($nullableDates as $field) {
            if (($data[$field] ?? null) === '') {
                $data[$field] = null;
            }
        }

        if (($data['salario_diario'] ?? null) === '') {
            $data['salario_diario'] = null;
        }

        if (($data['semanas_prenatales_transferidas'] ?? null) === '') {
            $data['semanas_prenatales_transferidas'] = null;
        }

        if (($data['work_center_id'] ?? null) === '') {
            $data['work_center_id'] = null;
        }

        $sexo = $data['sexo'] ?? null;

        if ($sexo !== 'mujer') {
            $data['estado_gestacion'] = null;
            $data['fecha_probable_parto'] = null;
            $data['fecha_real_parto'] = null;
            $data['semanas_prenatales_transferidas'] = null;
            $data['tipo_licencia'] = null;
            $data['fecha_lactancia'] = null;
            $data['fecha_adopcion'] = null;
            $data['peligro_salud'] = false;
        }

        if ($sexo !== 'hombre') {
            $data['fecha_permiso_paternidad'] = null;
        }

        $firstWorkingDay = collect($data['horario_pactado'])
            ->first(fn (array $day): bool => (bool) ($day['labora'] ?? false));

        if ($firstWorkingDay !== null) {
            $data['hora_entrada'] = $firstWorkingDay['entrada'] ?? null;
            $data['hora_salida'] = $firstWorkingDay['salida'] ?? null;
            $data['descanso_inicio'] = $firstWorkingDay['interrupcion_inicio'] ?? null;
            $data['descanso_fin'] = $firstWorkingDay['interrupcion_fin'] ?? null;
        }

        return $data;
    }
}
