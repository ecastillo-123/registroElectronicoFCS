<?php

namespace App\Filament\Central\Resources\DocumentoResource\Pages;

use App\Filament\Central\Resources\DocumentoResource;
use Filament\Resources\Pages\EditRecord;

class EditDocumento extends EditRecord
{
    protected static string $resource = DocumentoResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['updated_by'] = auth()->id();

        return $data;
    }
}
