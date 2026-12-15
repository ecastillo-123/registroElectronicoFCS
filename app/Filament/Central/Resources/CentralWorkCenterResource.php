<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralWorkCenterResource\Pages\ListCentralWorkCenters;
use App\Models\WorkCenter;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CentralWorkCenterResource extends CentralReadOnlyResource
{
    protected static ?string $model = WorkCenter::class;

    protected static ?string $slug = 'centros-de-trabajo';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Centros de Trabajo / Sucursales';

    protected static ?string $modelLabel = 'Centro de Trabajo / Sucursal';

    protected static ?string $pluralModelLabel = 'Centros de Trabajo / Sucursales';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nombre')
            ->columns([
                TextColumn::make('nombre')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('direccion')
                    ->label('Dirección')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('lat')
                    ->label('Latitud')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 6))
                    ->toggleable(),
                TextColumn::make('lng')
                    ->label('Longitud')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 6))
                    ->toggleable(),
                TextColumn::make('radio_metros')
                    ->label('Radio (m)')
                    ->sortable()
                    ->formatStateUsing(fn ($state) => number_format($state).' m'),
                TextColumn::make('employees_count')
                    ->label('Colaboradores')
                    ->counts('employees')
                    ->sortable(),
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
        return 'Centros de Trabajo / Sucursales';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Nombre',
            'Dirección',
            'Latitud',
            'Longitud',
            'Radio (m)',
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
        /** @var WorkCenter $record */

        return [
            (string) ($record->nombre ?? ''),
            (string) ($record->direccion ?? ''),
            number_format((float) $record->lat, 6),
            number_format((float) $record->lng, 6),
            number_format((int) $record->radio_metros),
            $record->employees->count(),
            $record->activo ? 'Activo' : 'Inactivo',
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralWorkCenters::route('/'),
        ];
    }
}
