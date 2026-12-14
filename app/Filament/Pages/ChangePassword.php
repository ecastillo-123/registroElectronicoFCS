<?php

namespace App\Filament\Pages;

use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ChangePassword extends Page
{
    protected static ?string $slug = 'change-password';

    protected static ?string $title = 'Cambiar contraseña';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.change-password';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function changePassword(): void
    {
        $user = auth()->user();

        abort_unless($user !== null, 403);

        $this->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($this->current_password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'La contraseña actual es incorrecta.',
            ]);
        }

        $user->forceFill([
            'password' => $this->password,
            'must_change_password' => false,
        ])->save();

        $user->tokens()->delete();

        session()->regenerate();

        $this->redirect(Filament::getUrl(), navigate: false);
    }
}
