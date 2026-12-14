<?php

namespace App\Filament\Central\Pages;

use App\Filament\Central\Widgets\CentralMetricsOverview;
use Filament\Pages\Dashboard as BaseDashboard;

class CentralDashboard extends BaseDashboard
{
    protected static ?string $title = 'Métricas globales';

    protected static ?string $navigationLabel = 'Métricas globales';

    public function getColumns(): int|array
    {
        return 1;
    }

    public function getWidgets(): array
    {
        return [CentralMetricsOverview::class];
    }
}
