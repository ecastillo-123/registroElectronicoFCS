<?php

namespace App\Filament\Central\Resources\CentralCorrectionRequestResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralCorrectionRequestResource;

class ListCentralCorrectionRequests extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralCorrectionRequestResource::class;
}
