<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralLeaveRequestResource\Pages\ListCentralLeaveRequests;
use App\Models\LeaveRequest;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CentralLeaveRequestResource extends CentralReadOnlyResource
{
    protected static ?string $model = LeaveRequest::class;

    protected static ?string $slug = 'vacaciones-ausencias';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static string|\UnitEnum|null $navigationGroup = 'Operación';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Vacaciones y Ausencias';

    protected static ?string $modelLabel = 'Registro de ausencia';

    protected static ?string $pluralModelLabel = 'Vacaciones y Ausencias';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('employee.nombre_completo')
                    ->label('Colaborador')
                    ->searchable(['nombre', 'apellido_paterno', 'apellido_materno'])
                    ->description(fn (LeaveRequest $record): ?string => $record->employee?->numero_empleado),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => LeaveRequest::TIPOS[$state] ?? ucfirst($state))
                    ->color(fn (string $state): string => match (true) {
                        $state === 'vacaciones' => 'info',
                        $state === 'permiso_con_goce' => 'success',
                        $state === 'permiso_sin_goce' => 'warning',
                        str_starts_with($state, 'incapacidad_') => 'danger',
                        $state === 'permiso_paternidad' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('fecha_inicio')
                    ->label('Fecha de inicio')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('fecha_fin')
                    ->label('Fecha de fin')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('dias')
                    ->label('Días')
                    ->sortable(),
                TextColumn::make('estatus')
                    ->label('Estatus')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => LeaveRequest::ESTATUS[$state] ?? ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        'autorizado' => 'success',
                        'pendiente' => 'warning',
                        'rechazado' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('nota')
                    ->label('Nota / Comentario')
                    ->limit(50)
                    ->placeholder('—')
                    ->tooltip(fn (LeaveRequest $record): ?string => $record->nota),
            ])
            ->defaultSort('fecha_inicio', 'desc')
            ->filters([
                SelectFilter::make('employee_id')
                    ->label('Colaborador')
                    ->relationship('employee', 'numero_empleado')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(LeaveRequest::TIPOS),
                SelectFilter::make('estatus')
                    ->label('Estatus')
                    ->options(LeaveRequest::ESTATUS),
                Filter::make('rango_fechas')
                    ->label('Rango de fechas')
                    ->schema([
                        DatePicker::make('desde')
                            ->label('Desde')
                            ->native(false),
                        DatePicker::make('hasta')
                            ->label('Hasta')
                            ->native(false),
                    ])
                    ->columns(2)
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                filled($data['desde'] ?? null),
                                fn (Builder $query) => $query->whereDate('fecha_inicio', '>=', $data['desde']),
                            )
                            ->when(
                                filled($data['hasta'] ?? null),
                                fn (Builder $query) => $query->whereDate('fecha_fin', '<=', $data['hasta']),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if (filled($data['desde'] ?? null)) {
                            $indicators['desde'] = 'Desde: '.date('d/m/Y', strtotime($data['desde']));
                        }
                        if (filled($data['hasta'] ?? null)) {
                            $indicators['hasta'] = 'Hasta: '.date('d/m/Y', strtotime($data['hasta']));
                        }

                        return $indicators;
                    }),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Vacaciones y Ausencias';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Colaborador',
            'Tipo',
            'Fecha inicio',
            'Fecha fin',
            'Días',
            'Estatus',
            'Nota',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function exportEagerLoad(): array
    {
        return ['employee'];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var LeaveRequest $record */
        $employee = $record->employee;

        return [
            $employee
                ? trim(($employee->numero_empleado ?? '').' — '.($employee->nombre_completo ?? ''))
                : '',
            (string) $record->tipo_label,
            $record->fecha_inicio?->format('d/m/Y') ?? '',
            $record->fecha_fin?->format('d/m/Y') ?? '',
            $record->dias !== null ? (int) $record->dias : '',
            (string) $record->estatus_label,
            (string) ($record->nota ?? ''),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralLeaveRequests::route('/'),
        ];
    }
}
