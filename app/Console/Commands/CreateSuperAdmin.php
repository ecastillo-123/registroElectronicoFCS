<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Tenancy\RoleBootstrapper;
use Illuminate\Console\Command;

class CreateSuperAdmin extends Command
{
    protected $signature = 'tenancy:create-super-admin
                            {--name= : Nombre del super administrador}
                            {--email= : Correo electrónico}
                            {--username= : Usuario de acceso}
                            {--password= : Contraseña inicial}';

    protected $description = 'Crea el único super administrador central (bootstrap env-driven)';

    public function handle(): int
    {
        RoleBootstrapper::ensure();

        $existing = User::query()
            ->whereHas('roles', fn ($query) => $query->where('name', 'super_admin'))
            ->exists();

        if ($existing) {
            $this->error('Ya existe un super administrador. Solo se permite uno.');

            return self::FAILURE;
        }

        $name = $this->option('name') ?: config('tenancy.super_admin.name');
        $email = $this->option('email') ?: config('tenancy.super_admin.email');
        $username = $this->option('username') ?: config('tenancy.super_admin.username');
        $password = $this->option('password') ?: config('tenancy.super_admin.password');

        if (blank($name) || blank($email) || blank($username) || blank($password)) {
            $this->error('Faltan credenciales: usa --name/--email/--username/--password o las variables TENANCY_SUPER_ADMIN_*.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists() || User::query()->where('username', $username)->exists()) {
            $this->error('El usuario o correo ya están en uso.');

            return self::FAILURE;
        }

        $user = User::create([
            'name' => (string) $name,
            'username' => (string) $username,
            'email' => (string) $email,
            'password' => (string) $password,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $user->assignRole('super_admin');

        $this->info('Super administrador creado correctamente.');

        return self::SUCCESS;
    }
}
