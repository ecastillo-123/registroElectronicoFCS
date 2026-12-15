<?php

namespace App\Filament\Central\Pages;

use App\Filament\Pages\ReportsPage;
use App\Tenancy\CentralTenantContext;
use Illuminate\Contracts\Support\Htmlable;

class CentralReportsPage extends ReportsPage
{
    public function getSubheading(): string|Htmlable|null
    {
        $company = app(CentralTenantContext::class)->selectedCompany();

        return $company
            ? "Cooperativa: {$company->nombre} · Solo consulta"
            : 'Sin cooperativa activa';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return array_merge(parent::getViewData(), [
            'generarUrl' => route('central.reportes.generar'),
        ]);
    }
}
