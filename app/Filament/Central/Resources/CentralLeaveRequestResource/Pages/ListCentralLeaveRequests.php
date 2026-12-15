<?php

namespace App\Filament\Central\Resources\CentralLeaveRequestResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralLeaveRequestResource;

class ListCentralLeaveRequests extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralLeaveRequestResource::class;
}
