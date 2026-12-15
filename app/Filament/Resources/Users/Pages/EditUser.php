<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\TenantUserService;
use App\Tenancy\TenantManager;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    public ?string $temporaryPassword = null;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        if ($record instanceof User) {
            $companyId = app(TenantManager::class)->companyId();

            $data['role'] = $companyId !== null
                ? ($record->membershipFor($companyId)?->role ?? 'consulta')
                : ($record->getRoleNames()->first() ?? 'consulta');

            $data['employee_id'] = Employee::query()
                ->where('central_user_id', $record->getKey())
                ->value('id');
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $result = app(TenantUserService::class)->update(auth()->user(), $record, $data);

        $this->temporaryPassword = $result['temporary_password'];

        if ($this->temporaryPassword !== null) {
            Notification::make()
                ->title('Contraseña temporal actualizada')
                ->body("Contraseña temporal (se muestra una sola vez): {$this->temporaryPassword}")
                ->success()
                ->send();
        }

        return $result['user'];
    }
}
