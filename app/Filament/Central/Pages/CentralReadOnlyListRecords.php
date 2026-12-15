<?php

namespace App\Filament\Central\Pages;

use App\Filament\Central\Pages\Concerns\InteractsWithCentralExports;
use App\Tenancy\CentralTenantContext;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

abstract class CentralReadOnlyListRecords extends ListRecords
{
    use InteractsWithCentralExports;

    public function getSubheading(): string|Htmlable|null
    {
        $company = app(CentralTenantContext::class)->selectedCompany();

        return $company
            ? "Cooperativa: {$company->nombre} · Solo consulta"
            : 'Sin cooperativa activa';
    }

    protected function getHeaderActions(): array
    {
        return $this->getCentralExportActions();
    }
}
