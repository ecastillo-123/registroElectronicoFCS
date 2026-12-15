<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralIncidentResource\Pages\ListCentralIncidents;
use App\Models\Incident;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CentralIncidentResource extends CentralReadOnlyResource
{
    protected static ?string $model = Incident::class;

    protected static ?string $slug = 'incidencias';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|\UnitEnum|null $navigationGroup = 'Operación';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Incidencias';

    protected static ?string $modelLabel = 'Incidencia';

    protected static ?string $pluralModelLabel = 'Incidencias';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('employee.numero_empleado')
                    ->label('Colaborador')
                    ->searchable()
                    ->description(fn (Incident $record): ?string => $record->employee?->nombre_completo),
                TextColumn::make('employee.puesto')
                    ->label('Puesto, departamento, sucursal')
                    ->html()
                    ->formatStateUsing(fn ($state, Incident $record): string => collect([
                        $record->employee?->puesto,
                        $record->employee?->departamento,
                        $record->employee?->workCenter?->nombre,
                    ])->filter()->map(fn ($line): string => e($line))->implode('<br>')),
                TextColumn::make('check_in_id')
                    ->label('Registro original')
                    ->placeholder('—'),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge(),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge(),
                TextColumn::make('aprobado_at')
                    ->label('Resuelta')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('motivo')
                    ->label('Motivo')
                    ->limit(50),
                TextColumn::make('created_at')
                    ->label('Creada')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(Incident::ESTADOS),
                SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(Incident::TIPOS),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Incidencias';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Colaborador',
            'Puesto / departamento / sucursal',
            'Registro original',
            'Tipo',
            'Estado',
            'Motivo',
            'Creada',
            'Resuelta',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function exportEagerLoad(): array
    {
        return ['employee.workCenter'];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var Incident $record */
        $employee = $record->employee;

        return [
            $employee
                ? trim(($employee->numero_empleado ?? '').' — '.($employee->nombre_completo ?? ''))
                : '',
            collect([
                $employee?->puesto,
                $employee?->departamento,
                $employee?->workCenter?->nombre,
            ])->filter()->implode(' / '),
            $record->check_in_id !== null ? (string) $record->check_in_id : '',
            (string) $record->tipo_label,
            (string) $record->estado_label,
            (string) ($record->motivo ?? ''),
            $record->created_at?->format('d/m/Y H:i') ?? '',
            $record->aprobado_at?->format('d/m/Y H:i') ?? '',
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralIncidents::route('/'),
        ];
    }
}
