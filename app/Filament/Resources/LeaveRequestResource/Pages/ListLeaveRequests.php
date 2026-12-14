<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Filament\Resources\LeaveRequestResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLeaveRequests extends ListRecords
{
    protected static string $resource = LeaveRequestResource::class;

    protected static ?string $title = 'Vacaciones y Ausencias';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('pdf')
                ->label('PDF / Imprimir')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn (): string => route('admin.vacaciones-ausencias.pdf', $this->pdfFilters()))
                ->openUrlInNewTab(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pdfFilters(): array
    {
        return array_filter([
            'employee_id' => data_get($this->tableFilters, 'employee_id.value'),
            'tipo' => data_get($this->tableFilters, 'tipo.value'),
            'estatus' => data_get($this->tableFilters, 'estatus.value'),
            'desde' => data_get($this->tableFilters, 'rango_fechas.desde'),
            'hasta' => data_get($this->tableFilters, 'rango_fechas.hasta'),
        ], fn ($value): bool => filled($value));
    }
}
