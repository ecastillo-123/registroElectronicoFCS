<?php

namespace App\Filament\Central\Resources\CentralIncidentResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralIncidentResource;

class ListCentralIncidents extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralIncidentResource::class;
}
