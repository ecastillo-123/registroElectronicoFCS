<?php

namespace App\Filament\Central\Resources\CentralCheckInResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralCheckInResource;

class ListCentralCheckIns extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralCheckInResource::class;
}
