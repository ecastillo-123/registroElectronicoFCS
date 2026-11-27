<?php

namespace App\Filament\Resources;

use App\Filament\Resources\IncidentResource\Pages;
use App\Models\CheckIn;
use App\Models\Employee;
use App\Models\Incident;
use App\Services\AuditService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class IncidentResource extends Resource
{
    protected static ?string $model = Incident::class;
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;
    protected static string|\UnitEnum|null $navigationGroup = 'Operación';
    protected static ?int $navigationSort = 2;
    protected static ?string $navigationLabel = 'Incidencias';
    protected static ?string $modelLabel = 'Incidencia';
    protected static ?string $pluralModelLabel = 'Incidencias';
    public static function canViewAny(): bool { return auth()->user()?->can('gestionar_incidencias') ?? false; }
    public static function form(Schema $schema): Schema { return $schema->components([Select::make('employee_id')->label('Colaborador')->relationship('employee', 'numero_empleado')->getOptionLabelFromRecordUsing(fn (Employee $record): string => trim("{$record->numero_empleado} - {$record->nombre_completo}"))->searchable(['numero_empleado', 'nombre', 'apellido_paterno', 'apellido_materno'])->preload()->live()->afterStateUpdated(fn (Set $set) => $set('check_in_id', null))->required(), Select::make('check_in_id')->label('Registro de jornada')->relationship('checkIn', 'id', fn (Builder $query, Get $get): Builder => filled($get('employee_id')) ? $query->where('employee_id', $get('employee_id'))->latest('fecha_dispositivo') : $query->whereRaw('1 = 0'))->getOptionLabelFromRecordUsing(fn (CheckIn $checkIn): string => ($checkIn->fecha_dispositivo?->format('d/m/Y H:i') ?? 'Sin fecha').' — '.ucfirst((string) $checkIn->tipo).' — '.$checkIn->estado_label)->searchable()->preload()->disabled(fn (Get $get): bool => blank($get('employee_id')))->helperText('Selecciona primero un colaborador para ver sus registros.'), Select::make('tipo')->label('Tipo')->options(['retardo' => 'Retardo', 'inasistencia' => 'Inasistencia', 'falla_dispositivo' => 'Falla de dispositivo', 'registro_faltante' => 'Registro faltante', 'otro' => 'Otro'])->required(), Textarea::make('motivo')->label('Motivo')->required(), Select::make('estado')->label('Estado')->options(['pendiente' => 'Pendiente', 'aprobado' => 'Aprobado', 'rechazado' => 'Rechazado', 'cancelado' => 'Cancelado'])->default('pendiente')->required()]); }
    public static function table(Table $table): Table { return $table->columns([TextColumn::make('employee.numero_empleado')->label('Colaborador')->searchable()->description(fn (Incident $record): ?string => $record->employee?->nombre_completo), TextColumn::make('employee.puesto')->label('Puesto, departamento, sucursal')->html()->formatStateUsing(fn ($state, Incident $record): string => collect([$record->employee?->puesto, $record->employee?->departamento, $record->employee?->workCenter?->nombre])->filter()->map(fn ($line): string => e($line))->implode('<br>')), TextColumn::make('check_in_id')->label('Registro original')->placeholder('—'), TextColumn::make('tipo')->label('Tipo')->badge(), TextColumn::make('estado')->label('Estado')->badge(), TextColumn::make('aprobado_at')->label('Resuelta')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(), TextColumn::make('motivo')->label('Motivo')->limit(50), TextColumn::make('created_at')->label('Creada')->dateTime('d/m/Y H:i')->sortable()])->recordActions([Action::make('aprobar')->label('Aprobar')->color('success')->icon('heroicon-o-check')->visible(fn (Incident $record) => $record->estado === 'pendiente')->requiresConfirmation()->action(function (Incident $record): void { AuditService::withoutGenericEvents(fn () => $record->update(['estado' => 'aprobado', 'aprobado_por' => auth()->id(), 'aprobado_at' => now()])); AuditService::append('approved', 'Incident', $record->id, ['current' => $record->toArray()]); }), Action::make('rechazar')->label('Rechazar')->color('danger')->visible(fn (Incident $record) => $record->estado === 'pendiente')->requiresConfirmation()->action(function (Incident $record): void { AuditService::withoutGenericEvents(fn () => $record->update(['estado' => 'rechazado', 'aprobado_por' => auth()->id(), 'aprobado_at' => now()])); AuditService::append('rejected', 'Incident', $record->id, ['current' => $record->toArray()]); })]); }
    public static function getPages(): array { return ['index' => Pages\ListIncidents::route('/'), 'create' => Pages\CreateIncident::route('/create'), 'edit' => Pages\EditIncident::route('/{record}/edit')]; }
}
