<?php

namespace App\Filament\Central\Resources\CentralCalendarDayResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralCalendarDayResource;

class ListCentralCalendarDays extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralCalendarDayResource::class;
}
