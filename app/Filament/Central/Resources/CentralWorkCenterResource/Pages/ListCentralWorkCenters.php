<?php

namespace App\Filament\Central\Resources\CentralWorkCenterResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralWorkCenterResource;

class ListCentralWorkCenters extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralWorkCenterResource::class;
}
