<?php

namespace App\Filament\Central\Resources\CooperativaResource\Pages;

use App\Filament\Central\Resources\CooperativaResource;
use App\Tenancy\TenantProvisioner;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCooperativa extends CreateRecord
{
    protected static string $resource = CooperativaResource::class;

    public ?string $temporaryUsername = null;

    public ?string $temporaryPassword = null;

    protected function handleRecordCreation(array $data): Model
    {
        $result = app(TenantProvisioner::class)->provisionNew($data);

        $this->temporaryUsername = $result['username'];
        $this->temporaryPassword = $result['password'];

        return $result['company'];
    }

    protected function getCreatedNotification(): ?Notification
    {
        if ($this->temporaryPassword === null) {
            return parent::getCreatedNotification();
        }

        return Notification::make()
            ->title('Cooperativa provisionada')
            ->body("Usuario: {$this->temporaryUsername} · Contraseña temporal (se muestra una sola vez): {$this->temporaryPassword}")
            ->success();
    }
}
