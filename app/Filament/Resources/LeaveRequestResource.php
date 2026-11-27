<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveRequestResource\Pages;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\AuditService;
use App\Services\VacationBalance;
use App\Services\WorkingDayCounter;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeaveRequestResource extends Resource
{
    protected static ?string $model = LeaveRequest::class;

    protected static ?string $slug = 'vacaciones-ausencias';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static string|\UnitEnum|null $navigationGroup = 'Operación';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Vacaciones y Ausencias';

    protected static ?string $modelLabel = 'Registro de ausencia';

    protected static ?string $pluralModelLabel = 'Vacaciones y Ausencias';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('gestionar_incidencias') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('employee_id')
                ->label('Colaborador')
                ->relationship('employee', 'numero_empleado')
                ->getOptionLabelFromRecordUsing(fn (Employee $record): string => trim("{$record->numero_empleado} - {$record->nombre_completo}"))
                ->searchable(['numero_empleado', 'nombre', 'apellido_paterno', 'apellido_materno'])
                ->preload()
                ->required()
                ->live()
                ->afterStateHydrated(fn ($state, Set $set) => self::syncVacationBalance($state, $set))
                ->afterStateUpdated(fn ($state, Set $set) => self::syncVacationBalance($state, $set)),
            Grid::make(2)
                ->schema([
                    TextInput::make('vacaciones_correspondientes')
                        ->label('Vacaciones por antigüedad')
                        ->suffix('días')
                        ->disabled()
                        ->dehydrated(false)
                        ->helperText('Días anuales que corresponden según la antigüedad (LFT art. 76).'),
                    TextInput::make('dias_pendientes_vacaciones')
                        ->label('Días pendientes de disfrutar')
                        ->suffix('días')
                        ->disabled()
                        ->dehydrated(false)
                        ->helperText('Días que corresponden en el ejercicio actual menos los disfrutados.'),
                ])
                ->columnSpanFull(),
            Select::make('tipo')
                ->label('Tipo')
                ->options(LeaveRequest::TIPOS)
                ->required(),
            DatePicker::make('fecha_inicio')
                ->label('Fecha de inicio')
                ->native(false)
                ->required()
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => $set('dias', self::calcularDias($get('fecha_inicio'), $get('fecha_fin')))),
            DatePicker::make('fecha_fin')
                ->label('Fecha de fin')
                ->native(false)
                ->required()
                ->live()
                ->minDate(fn (Get $get) => $get('fecha_inicio'))
                ->rules(['after_or_equal:fecha_inicio'])
                ->afterStateUpdated(fn (Get $get, Set $set) => $set('dias', self::calcularDias($get('fecha_inicio'), $get('fecha_fin')))),
            TextInput::make('dias')
                ->label('Días')
                ->numeric()
                ->disabled()
                ->dehydrated(false)
                ->helperText('Días laborables: excluye fines de semana y días festivos o de descanso del calendario laboral.'),
            Select::make('estatus')
                ->label('Estatus')
                ->options(LeaveRequest::ESTATUS)
                ->default('pendiente')
                ->required(),
            Textarea::make('nota')
                ->label('Nota / Comentario')
                ->rows(3)
                ->maxLength(1000),
        ]);
    }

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
            ->recordActions([
                EditAction::make(),
                Action::make('autorizar')
                    ->label('Autorizar')
                    ->color('success')
                    ->icon('heroicon-o-check')
                    ->visible(fn (LeaveRequest $record): bool => $record->estatus === 'pendiente')
                    ->requiresConfirmation()
                    ->action(function (LeaveRequest $record): void {
                        AuditService::withoutGenericEvents(fn () => $record->update(['estatus' => 'autorizado']));
                        AuditService::append('authorized', 'LeaveRequest', $record->id, ['current' => $record->toArray()]);
                    }),
                Action::make('rechazar')
                    ->label('Rechazar')
                    ->color('danger')
                    ->icon('heroicon-o-x-mark')
                    ->visible(fn (LeaveRequest $record): bool => $record->estatus === 'pendiente')
                    ->requiresConfirmation()
                    ->action(function (LeaveRequest $record): void {
                        AuditService::withoutGenericEvents(fn () => $record->update(['estatus' => 'rechazado']));
                        AuditService::append('rejected', 'LeaveRequest', $record->id, ['current' => $record->toArray()]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeaveRequests::route('/'),
            'create' => Pages\CreateLeaveRequest::route('/create'),
            'edit' => Pages\EditLeaveRequest::route('/{record}/edit'),
        ];
    }

    private static function calcularDias(mixed $inicio, mixed $fin): ?int
    {
        if (blank($inicio) || blank($fin)) {
            return null;
        }

        return WorkingDayCounter::count(Carbon::parse($inicio), Carbon::parse($fin));
    }

    private static function syncVacationBalance(mixed $employeeId, Set $set): void
    {
        $employee = filled($employeeId) ? Employee::query()->find($employeeId) : null;

        if (! $employee) {
            $set('vacaciones_correspondientes', null);
            $set('dias_pendientes_vacaciones', null);

            return;
        }

        $balance = app(VacationBalance::class);

        $set('vacaciones_correspondientes', $balance->entitledDays($employee));
        $set('dias_pendientes_vacaciones', $balance->pendingDays($employee));
    }
}
