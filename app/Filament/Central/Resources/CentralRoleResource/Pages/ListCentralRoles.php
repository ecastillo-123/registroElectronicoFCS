<?php

namespace App\Filament\Central\Resources\CentralRoleResource\Pages;

use App\Filament\Central\Pages\CentralReadOnlyListRecords;
use App\Filament\Central\Resources\CentralRoleResource;

class ListCentralRoles extends CentralReadOnlyListRecords
{
    protected static string $resource = CentralRoleResource::class;
}
