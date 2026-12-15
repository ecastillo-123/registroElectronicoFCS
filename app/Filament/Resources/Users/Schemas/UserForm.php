<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Employee;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos del usuario')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('username')
                            ->label('Usuario')
                            ->required()
                            ->maxLength(100),
                        TextInput::make('email')
                            ->label('Correo electrónico')
                            ->email()
                            ->maxLength(255)
                            ->helperText('Si se deja vacío se toma del colaborador seleccionado.'),
                        Select::make('role')
                            ->label('Rol en la cooperativa')
                            ->options([
                                'admin' => 'Administrador',
                                'revisor' => 'Revisor',
                                'consulta' => 'Consulta',
                            ])
                            ->default('consulta')
                            ->required(),
                        Select::make('employee_id')
                            ->label('Colaborador')
                            ->options(function (?User $record): array {
                                return Employee::query()
                                    ->where(function ($query) use ($record): void {
                                        $query->whereNull('central_user_id');

                                        if ($record instanceof User) {
                                            $query->orWhere('central_user_id', $record->getKey());
                                        }
                                    })
                                    ->orderBy('numero_empleado')
                                    ->get()
                                    ->mapWithKeys(fn (Employee $employee) => [$employee->id => "{$employee->numero_empleado} — {$employee->nombre_completo}"])
                                    ->all();
                            })
                            ->searchable()
                            ->placeholder('Sin colaborador')
                            ->helperText('Obligatorio cuando la cooperativa ya tiene colaboradores.'),
                        TextInput::make('password')
                            ->label('Contraseña temporal')
                            ->password()
                            ->revealable()
                            ->dehydrated(fn ($state) => filled($state))
                            ->helperText('Si se deja vacío se genera una contraseña temporal y se muestra una sola vez.'),
                        Toggle::make('is_active')
                            ->label('Usuario activo')
                            ->default(true),
                    ]),
            ]);
    }
}
