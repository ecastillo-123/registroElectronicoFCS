<?php
namespace App\Filament\Resources\CalendarDayResource\Pages;
use App\Filament\Resources\CalendarDayResource;
use App\Services\CalendarDayExporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\Response;
class ListCalendarDays extends ListRecords
{
    protected static string $resource = CalendarDayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('exportar_excel')
                ->label('Exportar Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(fn (): Response => $this->exportarExcel()),
            Action::make('exportar_pdf')
                ->label('Exportar PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->action(fn (): Response => $this->exportarPdf()),
        ];
    }

    protected function exportarExcel(): Response
    {
        return CalendarDayExporter::excel($this->getFilteredTableQuery()->get());
    }

    protected function exportarPdf(): Response
    {
        return CalendarDayExporter::pdf($this->getFilteredTableQuery()->get());
    }
}
