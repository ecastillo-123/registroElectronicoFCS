<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralRuleSetResource\Pages\ListCentralRuleSets;
use App\Models\RuleSet;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CentralRuleSetResource extends CentralReadOnlyResource
{
    protected static ?string $model = RuleSet::class;

    protected static ?string $slug = 'reglas-de-jornada';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Reglas de jornada';

    protected static ?string $modelLabel = 'Regla';

    protected static ?string $pluralModelLabel = 'Reglas';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('vigente_desde', 'desc')
            ->columns([
                TextColumn::make('nombre')
                    ->label('Nombre')
                    ->searchable(),
                TextColumn::make('version')
                    ->label('Versión'),
                TextColumn::make('vigente_desde')
                    ->label('Desde')
                    ->date('d/m/Y'),
                TextColumn::make('vigente_hasta')
                    ->label('Hasta')
                    ->date('d/m/Y')
                    ->placeholder('Sin vencimiento'),
                TextColumn::make('horas_diarias')
                    ->label('Horas diarias'),
                TextColumn::make('activo')
                    ->label('Activa')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Activa' : 'Inactiva')
                    ->color(fn ($state): string => $state ? 'success' : 'danger'),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Reglas de jornada';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Nombre',
            'Versión',
            'Vigente desde',
            'Vigente hasta',
            'Horas diarias',
            'Activa',
        ];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var RuleSet $record */

        return [
            (string) ($record->nombre ?? ''),
            (string) ($record->version ?? ''),
            $record->vigente_desde?->format('d/m/Y') ?? '',
            $record->vigente_hasta?->format('d/m/Y') ?? '—',
            (string) ($record->horas_diarias ?? ''),
            $record->activo ? 'Activa' : 'Inactiva',
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralRuleSets::route('/'),
        ];
    }
}
