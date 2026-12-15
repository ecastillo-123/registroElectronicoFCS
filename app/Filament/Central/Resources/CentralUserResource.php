<?php

namespace App\Filament\Central\Resources;

use App\Filament\Central\Resources\CentralUserResource\Pages\ListCentralUsers;
use App\Models\User;
use App\Services\EmployeeResolver;
use App\Tenancy\CentralTenantContext;
use App\Tenancy\TenantManager;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CentralUserResource extends CentralReadOnlyResource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'usuarios';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogos';

    protected static ?string $navigationLabel = 'Usuarios';

    protected static ?string $modelLabel = 'Usuario';

    protected static ?string $pluralModelLabel = 'Usuarios';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $companyId = app(TenantManager::class)->companyId();

        if ($companyId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereHas('memberships', fn (Builder $query) => $query->where('company_id', $companyId))
            ->whereDoesntHave('roles', fn (Builder $query) => $query->where('name', 'super_admin'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('username')
                    ->label('Usuario')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Correo')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('employee')
                    ->label('Colaborador')
                    ->placeholder('—')
                    ->getStateUsing(function (User $record): ?string {
                        $employee = app(EmployeeResolver::class)->forUser($record);

                        return $employee ? "{$employee->numero_empleado} — {$employee->nombre_completo}" : null;
                    }),
                TextColumn::make('role')
                    ->label('Rol')
                    ->badge()
                    ->getStateUsing(function (User $record): ?string {
                        $companyId = app(TenantManager::class)->companyId();

                        return $companyId !== null ? $record->membershipFor($companyId)?->role : null;
                    }),
                TextColumn::make('is_active')
                    ->label('Activo')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Activo' : 'Inactivo')
                    ->color(fn ($state): string => $state ? 'success' : 'danger'),
            ])
            ->filters([])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function exportTitle(): string
    {
        return 'Usuarios';
    }

    /**
     * @return array<int, string>
     */
    public static function exportHeadings(): array
    {
        return [
            'Nombre',
            'Usuario',
            'Correo',
            'Colaborador',
            'Rol',
            'Activo',
        ];
    }

    /**
     * @return array<int, string|int>
     */
    public static function exportRow(Model $record): array
    {
        /** @var User $record */
        $employee = app(EmployeeResolver::class)->forUser($record);
        $companyId = app(CentralTenantContext::class)->selectedCompany()?->getKey();
        $role = $companyId !== null ? $record->membershipFor($companyId)?->role : null;

        return [
            (string) ($record->name ?? ''),
            (string) ($record->username ?? ''),
            (string) ($record->email ?? ''),
            $employee
                ? trim(($employee->numero_empleado ?? '').' — '.($employee->nombre_completo ?? ''))
                : '',
            (string) ($role ?? ''),
            $record->is_active ? 'Activo' : 'Inactivo',
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCentralUsers::route('/'),
        ];
    }
}
