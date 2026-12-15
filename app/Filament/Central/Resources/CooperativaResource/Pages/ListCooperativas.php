<?php

namespace App\Filament\Central\Resources\CooperativaResource\Pages;

use App\Filament\Central\Resources\CooperativaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCooperativas extends ListRecords
{
    protected static string $resource = CooperativaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
