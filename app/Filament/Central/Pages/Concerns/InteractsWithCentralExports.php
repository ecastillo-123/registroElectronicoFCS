<?php

namespace App\Filament\Central\Pages\Concerns;

use App\Services\CentralCatalogExporter;
use App\Tenancy\CentralTenantContext;
use Filament\Actions\Action;
use Symfony\Component\HttpFoundation\Response;

trait InteractsWithCentralExports
{
    /**
     * @return array<int, Action>
     */
    protected function getCentralExportActions(): array
    {
        return [
            Action::make('exportar_excel')
                ->label('Exportar Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(fn (): Response => $this->exportCentralExcel()),
            Action::make('exportar_pdf')
                ->label('Exportar PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->action(fn (): Response => $this->exportCentralPdf()),
        ];
    }

    /**
     * @return array{0: string, 1: array<int, string>, 2: array<int, array<int, mixed>>}
     */
    protected function buildCentralExportPayload(): array
    {
        $resource = static::getResource();
        $query = $this->getFilteredTableQuery();

        if (method_exists($resource, 'exportEagerLoad')) {
            $eagerLoad = $resource::exportEagerLoad();

            if ($eagerLoad !== []) {
                $query->with($eagerLoad);
            }
        }

        $records = $query->get();

        $rows = $records
            ->map(fn ($record): array => $resource::exportRow($record))
            ->all();

        return [
            $resource::exportTitle(),
            $resource::exportHeadings(),
            $rows,
        ];
    }

    protected function exportCentralExcel(): Response
    {
        [$title, $headings, $rows] = $this->buildCentralExportPayload();

        return CentralCatalogExporter::excel(
            $title,
            $headings,
            $rows,
            app(CentralTenantContext::class)->selectedCompany()?->nombre,
        );
    }

    protected function exportCentralPdf(): Response
    {
        [$title, $headings, $rows] = $this->buildCentralExportPayload();

        return CentralCatalogExporter::pdf(
            $title,
            $headings,
            $rows,
            app(CentralTenantContext::class)->selectedCompany()?->nombre,
        );
    }
}
