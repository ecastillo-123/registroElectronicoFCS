<?php

namespace App\Filament\Central\Resources\CentralShiftResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralShiftResource;

class ListCentralShifts extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralShiftResource::class;
}
