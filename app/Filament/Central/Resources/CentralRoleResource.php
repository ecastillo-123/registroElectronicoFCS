<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralRoleResource\Pages\ListCentralRoles;
use App\Models\Role;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CentralRoleResource extends CentralReadOnlyResource
{
    protected static ?string $model = Role::class;

    protected static ?string $slug = 'roles';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Roles';

    protected static ?string $modelLabel = 'Rol';

    protected static ?string $pluralModelLabel = 'Roles';

    protected static function requiresTenant(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        // super_admin is a system role and is not exposed in the central catalog.
        return parent::getEloquentQuery()->where('name', '!=', 'super_admin');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Rol')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->badge()
                    ->color('primary'),
                TextColumn::make('permissions_count')
                    ->label('Permisos')
                    ->counts('permissions')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('users_count')
                    ->label('Usuarios')
                    ->counts('users')
                    ->badge()
                    ->color('gray'),
            ])
            ->filters([])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Roles';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Rol',
            'Permisos',
            'Usuarios',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function exportEagerLoad(): array
    {
        return ['permissions', 'users'];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var Role $record */

        return [
            (string) ($record->name ?? ''),
            $record->permissions->count(),
            $record->users->count(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralRoles::route('/'),
        ];
    }
}
