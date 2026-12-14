<?php

namespace App\Filament\Central\Resources\CooperativaResource\Pages;

use App\Filament\Central\Resources\CooperativaResource;
use App\Models\Company;
use App\Tenancy\TenantProvisioner;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCooperativa extends EditRecord
{
    protected static string $resource = CooperativaResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->getRecord();

        if ($record instanceof Company && CooperativaResource::identityLocked($record)) {
            $errors = [];

            if (array_key_exists('slug', $data) && $data['slug'] !== $record->slug) {
                $errors['slug'] = 'El slug de una cooperativa provisionada no puede modificarse.';
            }

            if (array_key_exists('db_name', $data) && $data['db_name'] !== $record->db_name) {
                $errors['db_name'] = 'La base de datos de una cooperativa provisionada no puede modificarse.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->fill($data);
        $record->save();

        if ($record->status !== 'active') {
            app(TenantProvisioner::class)->provision($record->fresh());
        }

        return $record->fresh();
    }
}
