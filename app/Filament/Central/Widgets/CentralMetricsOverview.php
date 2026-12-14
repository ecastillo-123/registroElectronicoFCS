<?php

namespace App\Filament\Central\Widgets;

use App\Services\GlobalMetricsService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CentralMetricsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected function getStats(): array
    {
        $snapshot = app(GlobalMetricsService::class)->snapshot();
        $totals = $snapshot['totals'];

        return [
            Stat::make('Cooperativas activas', count($snapshot['companies']))
                ->description('Catálogo central (lectura en vivo)')
                ->color('primary'),
            Stat::make('Colaboradores', $totals['employees'])
                ->description('Suma entre tenants activos')
                ->color('info'),
            Stat::make('Registros de jornada', $totals['check_ins'])
                ->description('Solo lectura, sin escrituras en tenants')
                ->color('success'),
            Stat::make('Dispositivos', $totals['devices'])
                ->description('Dispositivos registrados en tenants')
                ->color('warning'),
        ];
    }
}
