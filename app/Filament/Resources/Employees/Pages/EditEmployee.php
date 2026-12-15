<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\Concerns\HasEmployeeSheetActions;
use App\Filament\Resources\Employees\Schemas\EmployeeForm;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEmployee extends EditRecord
{
    use HasEmployeeSheetActions;

    protected static string $resource = EmployeeResource::class;

    protected function getFormActions(): array
    {
        return [
            ...parent::getFormActions(),
            ...$this->employeeSheetActions(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return EmployeeForm::normalizeData($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
