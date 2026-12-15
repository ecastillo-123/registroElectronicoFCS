<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralCalendarDayResource\Pages\ListCentralCalendarDays;
use App\Models\CalendarDay;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CentralCalendarDayResource extends CentralReadOnlyResource
{
    protected static ?string $model = CalendarDay::class;

    protected static ?string $slug = 'dias-inhabiles';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Días inhábiles';

    protected static ?string $modelLabel = 'Día inhábil';

    protected static ?string $pluralModelLabel = 'Días inhábiles';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('fecha')
            ->columns([
                TextColumn::make('fecha')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => CalendarDay::TIPOS[$state] ?? ucfirst($state)),
                TextColumn::make('etiqueta')
                    ->label('Etiqueta')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(CalendarDay::TIPOS),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Días inhábiles';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Fecha',
            'Tipo',
            'Etiqueta',
        ];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var CalendarDay $record */

        return [
            $record->fecha?->format('d/m/Y') ?? '',
            (string) ($record->tipo_label ?? $record->tipo ?? ''),
            (string) ($record->etiqueta ?? ''),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralCalendarDays::route('/'),
        ];
    }
}
