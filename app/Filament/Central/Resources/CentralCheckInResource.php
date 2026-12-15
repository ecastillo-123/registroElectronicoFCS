<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralCheckInResource\Pages\ListCentralCheckIns;
use App\Models\CheckIn;
use App\Services\EmployeeResolver;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CentralCheckInResource extends CentralReadOnlyResource
{
    protected static ?string $model = CheckIn::class;

    protected static ?string $slug = 'registros-de-jornada';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Operación';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Registros de Jornada';

    protected static ?string $modelLabel = 'Registro';

    protected static ?string $pluralModelLabel = 'Registros';

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Registro')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Fecha')
                            ->dateTime('d/m/Y H:i:s'),
                        TextEntry::make('tipo')
                            ->label('Tipo')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => ucfirst($state))
                            ->color(fn (string $state): string => $state === CheckIn::TIPO_ENTRADA ? 'success' : 'warning'),
                        TextEntry::make('dentro_rango')
                            ->label('¿Dentro del área?')
                            ->badge()
                            ->formatStateUsing(fn (bool $state) => $state ? 'Dentro' : 'Fuera')
                            ->color(fn (bool $state) => $state ? 'success' : 'danger'),
                        TextEntry::make('distancia_metros')
                            ->label('Distancia al centro')
                            ->formatStateUsing(fn ($state) => $state !== null ? number_format((float) $state, 1).' m' : '—'),
                        TextEntry::make('validado')
                            ->label('Estatus')
                            ->badge()
                            ->formatStateUsing(fn ($state) => match ($state) {
                                true => 'Aprobado',
                                false => 'Rechazado',
                                default => 'Pendiente',
                            })
                            ->color(fn ($state) => match ($state) {
                                true => 'success',
                                false => 'danger',
                                default => 'gray',
                            }),
                        TextEntry::make('validado_por')
                            ->label('Validado por')
                            ->formatStateUsing(fn ($state) => $state ?: '—'),
                    ]),
                Section::make('Colaborador y usuario')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('employee.numero_empleado')
                            ->label('No. colaborador'),
                        TextEntry::make('employee.nombre_completo')
                            ->label('Colaborador'),
                        TextEntry::make('user_id')
                            ->label('Usuario')
                            ->formatStateUsing(fn ($state) => app(EmployeeResolver::class)->userById(is_numeric($state) ? (int) $state : null)?->email ?? '—'),
                        TextEntry::make('workCenter.nombre')
                            ->label('Centro de trabajo')
                            ->placeholder('—'),
                    ]),
                Section::make('Dispositivo y coordenadas')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('device.marca')
                            ->label('Marca')
                            ->placeholder('—'),
                        TextEntry::make('device.modelo')
                            ->label('Modelo')
                            ->placeholder('—'),
                        TextEntry::make('device.uuid')
                            ->label('ID del dispositivo')
                            ->copyable()
                            ->placeholder('—'),
                        TextEntry::make('lat')
                            ->label('Coordenadas')
                            ->formatStateUsing(fn (CheckIn $record) => number_format((float) $record->lat, 6).', '.number_format((float) $record->lng, 6)),
                        TextEntry::make('precision_metros')
                            ->label('Precisión del GPS')
                            ->formatStateUsing(fn ($state) => $state !== null ? $state.' m' : '—'),
                        TextEntry::make('fecha_dispositivo')
                            ->label('Fecha del dispositivo')
                            ->dateTime('d/m/Y H:i:s')
                            ->placeholder('—'),
                    ]),
                Section::make('Nota')
                    ->schema([
                        TextEntry::make('nota')
                            ->placeholder('Sin nota.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('fecha_dispositivo')
                    ->label('Fecha')
                    ->getStateUsing(fn (CheckIn $record): string => ($record->fecha_dispositivo ?? $record->created_at)?->format('d/m/Y') ?? '')
                    ->sortable()
                    ->weight('bold')
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('hora')
                    ->label('Hora')
                    ->getStateUsing(fn (CheckIn $record): string => ($record->fecha_dispositivo ?? $record->created_at)?->format('H:i:s') ?? '')
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => $state === CheckIn::TIPO_ENTRADA ? 'success' : 'warning')
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('employee.numero_empleado')
                    ->label('No. colaborador')
                    ->searchable()
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('employee.nombre_completo')
                    ->label('Colaborador')
                    ->searchable()
                    ->limit(25)
                    ->tooltip(fn (CheckIn $record) => $record->employee?->nombre_completo)
                    ->description(fn (CheckIn $record) => app(EmployeeResolver::class)->userById($record->user_id)?->email)
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('device.modelo')
                    ->label('Dispositivo')
                    ->placeholder('—')
                    ->limit(15)
                    ->tooltip(fn (CheckIn $record) => $record->device?->modelo)
                    ->description(fn (CheckIn $record) => $record->device?->marca)
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('workCenter.direccion')
                    ->label('Dirección')
                    ->placeholder('—')
                    ->limit(25)
                    ->tooltip(fn (CheckIn $record) => $record->workCenter?->direccion)
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('workCenter.nombre')
                    ->label('Centro de trabajo')
                    ->placeholder('—')
                    ->limit(20)
                    ->tooltip(fn (CheckIn $record) => $record->workCenter?->nombre)
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('lat')
                    ->label('Ubicación')
                    ->formatStateUsing(fn (CheckIn $record) => number_format((float) $record->lat, 3).', '.number_format((float) $record->lng, 3))
                    ->description(fn (CheckIn $record) => $record->distancia_metros !== null ? number_format((float) $record->distancia_metros, 0).' m' : null)
                    ->placeholder('—')
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('clasificacion_horario')
                    ->label('Clasificación horario')
                    ->badge()
                    ->formatStateUsing(fn (CheckIn $record) => $record->clasificacion_horario_detalle)
                    ->color(fn (?string $state): string => match ($state) {
                        CheckIn::CLASIFICACION_TEMPRANO => 'info',
                        CheckIn::CLASIFICACION_A_TIEMPO => 'success',
                        CheckIn::CLASIFICACION_TARDE => 'danger',
                        CheckIn::CLASIFICACION_SALIDA_TEMPRANA => 'warning',
                        CheckIn::CLASIFICACION_SALIDA_TARDE => 'gray',
                        CheckIn::CLASIFICACION_DESCANSO => 'info',
                        default => 'gray',
                    })
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('dentro_rango')
                    ->label('¿Dentro del área?')
                    ->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Dentro' : 'Fuera')
                    ->color(fn (bool $state) => $state ? 'success' : 'danger')
                    ->extraAttributes(['class' => 'text-xs']),
                TextColumn::make('validado')
                    ->label('Estatus')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        true => 'Aprobado',
                        false => 'Rechazado',
                        default => 'Pendiente',
                    })
                    ->color(fn ($state) => match ($state) {
                        true => 'success',
                        false => 'danger',
                        default => 'gray',
                    })
                    ->extraAttributes(['class' => 'text-xs']),
            ])
            ->filters([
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
                                fn (Builder $query) => $query->whereDate('created_at', '>=', $data['desde']),
                            )
                            ->when(
                                filled($data['hasta'] ?? null),
                                fn (Builder $query) => $query->whereDate('created_at', '<=', $data['hasta']),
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
                Filter::make('numero_empleado')
                    ->label('No. de colaborador')
                    ->schema([
                        TextInput::make('value')
                            ->label('No. de colaborador')
                            ->placeholder('Ej. EMP-001')
                            ->autocomplete('off'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (! filled($data['value'] ?? null)) {
                            return $query;
                        }

                        return $query->whereHas('employee', function (Builder $query) use ($data): void {
                            $query->where('numero_empleado', 'like', '%'.$data['value'].'%');
                        });
                    })
                    ->indicateUsing(function (array $data): array {
                        return filled($data['value'] ?? null)
                            ? ['No. de colaborador: "'.$data['value'].'"']
                            : [];
                    }),
                Filter::make('nombre_empleado')
                    ->label('Nombre de colaborador')
                    ->schema([
                        TextInput::make('value')
                            ->label('Nombre de colaborador')
                            ->placeholder('Nombre o apellidos')
                            ->autocomplete('off'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (! filled($data['value'] ?? null)) {
                            return $query;
                        }
                        $busqueda = '%'.$data['value'].'%';

                        return $query->whereHas('employee', function (Builder $query) use ($busqueda): void {
                            $query->where(function (Builder $query) use ($busqueda): void {
                                $query->where('nombre', 'like', $busqueda)
                                    ->orWhere('apellido_paterno', 'like', $busqueda)
                                    ->orWhere('apellido_materno', 'like', $busqueda);
                            });
                        });
                    })
                    ->indicateUsing(function (array $data): array {
                        return filled($data['value'] ?? null)
                            ? ['Nombre: "'.$data['value'].'"']
                            : [];
                    }),
                SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options([
                        'entrada' => 'Entrada',
                        'salida' => 'Salida',
                    ]),
                SelectFilter::make('clasificacion_horario')
                    ->label('Clasificación horario')
                    ->options([
                        CheckIn::CLASIFICACION_TEMPRANO => 'Temprano',
                        CheckIn::CLASIFICACION_A_TIEMPO => 'A tiempo',
                        CheckIn::CLASIFICACION_TARDE => 'Tarde',
                        CheckIn::CLASIFICACION_SALIDA_TEMPRANA => 'Salida temprana',
                        CheckIn::CLASIFICACION_SALIDA_TARDE => 'Salida tarde',
                        CheckIn::CLASIFICACION_DESCANSO => 'Descanso',
                    ]),
                SelectFilter::make('work_center_id')
                    ->label('Centro de trabajo')
                    ->relationship('workCenter', 'nombre')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('employee_id')
                    ->label('Colaborador')
                    ->relationship('employee', 'numero_empleado')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('dentro_rango')
                    ->label('Dentro del área'),
                TernaryFilter::make('validado')
                    ->label('Estatus')
                    ->trueLabel('Aprobado')
                    ->falseLabel('Rechazado')
                    ->placeholder('Pendiente'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Ver detalle'),
            ])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Registros de Jornada';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Fecha',
            'Hora',
            'Tipo',
            'No. colaborador',
            'Colaborador',
            'Usuario',
            'Centro de trabajo',
            'Dispositivo',
            'Ubicación',
            'Distancia (m)',
            'Clasificación horario',
            'Dentro del área',
            'Estatus',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function exportEagerLoad(): array
    {
        return ['employee', 'workCenter', 'device', 'effects'];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var CheckIn $record */
        $fechaHora = $record->fecha_dispositivo ?? $record->created_at;
        $actorId = is_numeric($record->user_id) ? (int) $record->user_id : null;

        return [
            $fechaHora?->format('d/m/Y') ?? '',
            $fechaHora?->format('H:i:s') ?? '',
            ucfirst((string) $record->tipo),
            (string) ($record->employee?->numero_empleado ?? ''),
            (string) ($record->employee?->nombre_completo ?? ''),
            (string) (app(EmployeeResolver::class)->userById($actorId)?->email ?? ''),
            (string) ($record->workCenter?->nombre ?? ''),
            $record->device ? trim(($record->device->marca ?? '').' '.($record->device->modelo ?? '')) : '',
            $record->lat !== null && $record->lng !== null
                ? number_format((float) $record->lat, 3).', '.number_format((float) $record->lng, 3)
                : '',
            $record->distancia_metros !== null ? number_format((float) $record->distancia_metros, 1) : '',
            (string) $record->clasificacion_horario_detalle,
            $record->dentro_rango ? 'Dentro' : 'Fuera',
            (string) $record->estado_label,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralCheckIns::route('/'),
        ];
    }
}
