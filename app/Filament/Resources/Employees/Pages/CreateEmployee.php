<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\Concerns\HasEmployeeSheetActions;
use App\Filament\Resources\Employees\Schemas\EmployeeForm;
use App\Services\EmployeeOnboardingService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateEmployee extends CreateRecord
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

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return EmployeeForm::normalizeData($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $data = app(EmployeeOnboardingService::class)->linkFirstEmployeeToCreator(auth()->user(), $data);

        return parent::handleRecordCreation($data);
    }
}
