<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralCorrectionRequestResource\Pages\ListCentralCorrectionRequests;
use App\Models\CorrectionRequest;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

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

    public static function exportTitle(): string
    {
        return 'Correcciones';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Colaborador',
            'Registro original',
            'Tipo propuesto',
            'Fecha propuesta',
            'Estado',
            'Solicitada',
            'Resuelta',
            'Motivo',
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
        /** @var CorrectionRequest $record */
        $employee = $record->employee;

        return [
            $employee
                ? trim(($employee->numero_empleado ?? '').' — '.($employee->nombre_completo ?? ''))
                : '',
            $record->check_in_id !== null ? (string) $record->check_in_id : '',
            ucfirst((string) $record->tipo_propuesto),
            $record->fecha_hora_propuesta?->format('d/m/Y H:i') ?? '',
            (string) $record->estado_label,
            $record->created_at?->format('d/m/Y H:i') ?? '',
            $record->aprobado_at?->format('d/m/Y H:i') ?? '',
            (string) ($record->motivo ?? ''),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralCorrectionRequests::route('/'),
        ];
    }
}
