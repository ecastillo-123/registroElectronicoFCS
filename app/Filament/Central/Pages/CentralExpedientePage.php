<?php

namespace App\Filament\Central\Pages;

use App\Filament\Pages\ExpedientePage;
use App\Tenancy\CentralTenantContext;
use Illuminate\Contracts\Support\Htmlable;

class CentralExpedientePage extends ExpedientePage
{
    protected static ?string $slug = 'expediente';

    protected string $view = 'filament.pages.central-expediente';

    public function getSubheading(): string|Htmlable|null
    {
        $company = app(CentralTenantContext::class)->selectedCompany();

        return $company
            ? "Cooperativa: {$company->nombre} · Solo consulta"
            : 'Sin cooperativa activa';
    }
}
