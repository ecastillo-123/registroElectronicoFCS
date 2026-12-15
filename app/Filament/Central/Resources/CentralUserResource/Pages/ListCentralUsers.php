<?php

namespace App\Filament\Central\Resources\CentralUserResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralUserResource;

class ListCentralUsers extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralUserResource::class;
}
