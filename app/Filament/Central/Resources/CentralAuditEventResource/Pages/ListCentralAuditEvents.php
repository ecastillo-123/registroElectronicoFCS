<?php

namespace App\Filament\Central\Resources\CentralAuditEventResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralAuditEventResource;

class ListCentralAuditEvents extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralAuditEventResource::class;
}
