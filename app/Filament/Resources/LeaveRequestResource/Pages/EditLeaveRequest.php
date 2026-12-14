<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Filament\Resources\LeaveRequestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditLeaveRequest extends EditRecord
{
    protected static string $resource = LeaveRequestResource::class;

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction(),
            $this->getCancelFormAction(),
            Action::make('regresar')
                ->label('Regresar')
                ->tooltip('Volver a Vacaciones y Ausencias')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(LeaveRequestResource::getUrl('index')),
        ];
    }
}
