<?php

namespace App\Filament\Resources\Employees\Pages\Concerns;

use App\Filament\Resources\Employees\Schemas\EmployeeForm;
use App\Services\EmployeeSheetExporter;
use Filament\Actions\Action;
use Symfony\Component\HttpFoundation\Response;

trait HasEmployeeSheetActions
{
    /**
     * @return array<int, Action>
     */
    protected function employeeSheetActions(): array
    {
        return [
            Action::make('imprimir')
                ->label('Imprimir')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->alpineClickHandler('window.print()'),
            Action::make('exportar_pdf')
                ->label('Exportar PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->action(fn (): Response => $this->exportEmployeeSheetPdf()),
            Action::make('exportar_excel')
                ->label('Exportar Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(fn (): Response => $this->exportEmployeeSheetExcel()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function employeeSheetExportData(): array
    {
        $rawState = $this->form->getRawState();
        $data = is_array($rawState) && $rawState !== []
            ? $rawState
            : (is_array($this->data ?? null) ? $this->data : []);

        return EmployeeForm::normalizeData($data);
    }

    protected function exportEmployeeSheetPdf(): Response
    {
        return EmployeeSheetExporter::pdf($this->employeeSheetExportData());
    }

    protected function exportEmployeeSheetExcel(): Response
    {
        return EmployeeSheetExporter::excel($this->employeeSheetExportData());
    }
}
