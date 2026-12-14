<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use App\Services\EmployeeResolver;
use App\Services\TenantUserService;
use App\Tenancy\TenantManager;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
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
                ToggleColumn::make('is_active')
                    ->label('Activo')
                    ->updateStateUsing(function (User $record, mixed $state): bool {
                        try {
                            app(TenantUserService::class)->update(auth()->user(), $record, [
                                'is_active' => (bool) $state,
                            ]);

                            return (bool) $state;
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title('No se pudo actualizar el usuario')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();

                            return (bool) $record->fresh()->is_active;
                        }
                    }),
            ])
            ->filters([])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deactivate')
                        ->label('Desactivar')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $service = app(TenantUserService::class);
                            $actor = auth()->user();

                            foreach ($records as $record) {
                                if ($record instanceof User) {
                                    $service->deactivate($actor, $record);
                                }
                            }
                        }),
                ]),
            ]);
    }
}
