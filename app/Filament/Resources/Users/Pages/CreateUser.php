<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Services\TenantUserService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    public ?string $temporaryUsername = null;

    public ?string $temporaryPassword = null;

    protected function handleRecordCreation(array $data): Model
    {
        $result = app(TenantUserService::class)->create(auth()->user(), $data);

        $this->temporaryUsername = $result['user']->username;
        $this->temporaryPassword = $result['temporary_password'];

        return $result['user'];
    }

    protected function getCreatedNotification(): ?Notification
    {
        if ($this->temporaryPassword === null) {
            return parent::getCreatedNotification();
        }

        return Notification::make()
            ->title('Usuario creado')
            ->body("Usuario: {$this->temporaryUsername} · Contraseña temporal (se muestra una sola vez): {$this->temporaryPassword}")
            ->success();
    }
}
