<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\InstitutionalDashboard;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Inicio';

    public function getHeading(): string | Htmlable | null
    {
        return null;
    }

    public function getPageClasses(): array
    {
        return ['socap-dashboard-page'];
    }

    public function getWidgets(): array
    {
        return [InstitutionalDashboard::class];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
