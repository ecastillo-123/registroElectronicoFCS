<?php

namespace App\Filament\Central\Resources\CentralEmployeeResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralEmployeeResource;

class ListCentralEmployees extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralEmployeeResource::class;
}
