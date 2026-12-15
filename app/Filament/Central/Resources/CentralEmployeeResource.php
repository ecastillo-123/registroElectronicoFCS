<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralEmployeeResource\Pages\ListCentralEmployees;
use App\Models\Employee;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CentralEmployeeResource extends CentralReadOnlyResource
{
    protected static ?string $model = Employee::class;

    protected static ?string $slug = 'colaboradores';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Colaboradores';

    protected static ?string $modelLabel = 'Colaborador';

    protected static ?string $pluralModelLabel = 'Colaboradores';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('numero_empleado')
            ->columns([
                TextColumn::make('numero_empleado')
                    ->label('No. colaborador')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('nombre_completo')
                    ->label('Nombre completo')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Correo')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('workCenter.nombre')
                    ->label('Centro de trabajo')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('activo')
                    ->label('Activo')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Activo' : 'Inactivo')
                    ->color(fn ($state): string => $state ? 'success' : 'danger'),
            ])
            ->filters([
                SelectFilter::make('work_center_id')
                    ->label('Centro de trabajo')
                    ->relationship('workCenter', 'nombre')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('activo')
                    ->label('Activo'),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Colaboradores';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'No. colaborador',
            'Nombre completo',
            'Correo',
            'Teléfono',
            'Centro de trabajo',
            'Puesto',
            'Departamento',
            'Activo',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function exportEagerLoad(): array
    {
        return ['workCenter'];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var Employee $record */

        return [
            (string) ($record->numero_empleado ?? ''),
            (string) ($record->nombre_completo ?? ''),
            (string) ($record->email ?? ''),
            (string) ($record->telefono ?? ''),
            (string) ($record->workCenter?->nombre ?? ''),
            (string) ($record->puesto ?? ''),
            (string) ($record->departamento ?? ''),
            $record->activo ? 'Activo' : 'Inactivo',
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralEmployees::route('/'),
        ];
    }
}
