<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralCorrectionRequestResource\Pages\ListCentralCorrectionRequests;
use App\Models\CorrectionRequest;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CentralCorrectionRequestResource extends CentralReadOnlyResource
{
    protected static ?string $model = CorrectionRequest::class;

    protected static ?string $slug = 'correcciones';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|\UnitEnum|null $navigationGroup = 'Operación';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Correcciones';

    protected static ?string $modelLabel = 'Corrección';

    protected static ?string $pluralModelLabel = 'Correcciones';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('employee.numero_empleado')
                    ->label('Colaborador')
                    ->searchable(),
                TextColumn::make('check_in_id')
                    ->label('Registro original'),
                TextColumn::make('tipo_propuesto')
                    ->label('Tipo'),
                TextColumn::make('fecha_hora_propuesta')
                    ->label('Fecha propuesta')
                    ->dateTime('d/m/Y H:i'),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge(),
                TextColumn::make('aprobado_at')
                    ->label('Resuelto')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Solicitada')
                    ->dateTime('d/m/Y H:i'),
            ])
            ->filters([
                SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(CorrectionRequest::ESTADOS),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralCorrectionRequests::route('/'),
        ];
    }
}
