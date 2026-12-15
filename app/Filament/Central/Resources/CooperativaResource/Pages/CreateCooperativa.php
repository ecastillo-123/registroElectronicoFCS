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

    protected function afterCreate(): void
    {
        if ($this->temporaryPassword === null) {
            return;
        }

        session()->flash('cooperativa_admin_credentials', [
            'company' => (string) ($this->getRecord()?->nombre ?? ''),
            'username' => (string) $this->temporaryUsername,
            'password' => (string) $this->temporaryPassword,
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->title('Cooperativa creada')
            ->success();
    }
}
