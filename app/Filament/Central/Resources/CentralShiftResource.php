<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralShiftResource\Pages\ListCentralShifts;
use App\Models\Shift;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CentralShiftResource extends CentralReadOnlyResource
{
    protected static ?string $model = Shift::class;

    protected static ?string $slug = 'jornadas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Jornadas';

    protected static ?string $modelLabel = 'Jornada';

    protected static ?string $pluralModelLabel = 'Jornadas';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nombre')
            ->columns([
                TextColumn::make('codigo')
                    ->label('Código')
                    ->searchable(),
                TextColumn::make('nombre')
                    ->label('Nombre')
                    ->searchable(),
                TextColumn::make('hora_inicio')
                    ->label('Entrada'),
                TextColumn::make('hora_fin')
                    ->label('Salida'),
                TextColumn::make('employees_count')
                    ->label('Colaboradores')
                    ->counts('employees'),
                TextColumn::make('activo')
                    ->label('Activo')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Activo' : 'Inactivo')
                    ->color(fn ($state): string => $state ? 'success' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('activo')
                    ->label('Activo'),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Jornadas';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Código',
            'Nombre',
            'Hora entrada',
            'Hora salida',
            'Colaboradores',
            'Activo',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function exportEagerLoad(): array
    {
        return ['employees'];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var Shift $record */

        return [
            (string) ($record->codigo ?? ''),
            (string) ($record->nombre ?? ''),
            (string) ($record->hora_inicio ?? ''),
            (string) ($record->hora_fin ?? ''),
            $record->employees->count(),
            $record->activo ? 'Activo' : 'Inactivo',
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralShifts::route('/'),
        ];
    }
}
