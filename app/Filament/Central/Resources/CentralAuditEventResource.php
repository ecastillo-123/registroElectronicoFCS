<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralAuditEventResource\Pages\ListCentralAuditEvents;
use App\Models\AuditEvent;
use App\Services\EmployeeResolver;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CentralAuditEventResource extends CentralReadOnlyResource
{
    protected static ?string $model = AuditEvent::class;

    protected static ?string $slug = 'auditoria';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Sistema';

    protected static ?string $navigationLabel = 'Auditoría';

    protected static ?string $modelLabel = 'Evento de auditoría';

    protected static ?string $pluralModelLabel = 'Auditoría';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('ocurrido_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('tipo_evento')
                    ->label('Evento')
                    ->badge(),
                TextColumn::make('tipo_entidad')
                    ->label('Entidad'),
                TextColumn::make('entidad_id')
                    ->label('ID'),
                TextColumn::make('actor_id')
                    ->label('Usuario')
                    ->formatStateUsing(fn ($state) => app(EmployeeResolver::class)->userById(is_numeric($state) ? (int) $state : null)?->name ?? 'Sistema')
                    ->placeholder('Sistema'),
                TextColumn::make('hash')
                    ->label('Hash')
                    ->copyable()
                    ->limit(18),
                TextColumn::make('hash_anterior')
                    ->label('Hash anterior')
                    ->limit(18),
            ])
            ->filters([])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Auditoría';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Fecha',
            'Evento',
            'Entidad',
            'ID',
            'Usuario',
            'Hash',
            'Hash anterior',
        ];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var AuditEvent $record */
        $actorId = $record->actor_id;
        $actorName = is_numeric($actorId)
            ? (app(EmployeeResolver::class)->userById((int) $actorId)?->name ?? 'Sistema')
            : 'Sistema';

        return [
            $record->ocurrido_at?->format('d/m/Y H:i:s') ?? '',
            (string) ($record->tipo_evento ?? ''),
            (string) ($record->tipo_entidad ?? ''),
            $record->entidad_id !== null ? (string) $record->entidad_id : '',
            $actorName,
            (string) ($record->hash ?? ''),
            (string) ($record->hash_anterior ?? ''),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralAuditEvents::route('/'),
        ];
    }
}
