<?php

namespace App\Filament\Pages;

use App\Models\Employee;
use App\Services\ReportBuilder;
use Filament\Pages\Page;

class ReportsPage extends Page
{
    protected static ?string $navigationLabel = 'Reportes';

    protected static ?string $title = 'Reportes';

    protected static ?string $slug = 'reportes';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.reports';

    public static function getNavigationGroup(): ?string
    {
        return 'Reportes';
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-document-chart-bar';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ver_reportes') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'tipos' => ReportBuilder::tiposDisponibles(auth()->user()),
            'empleados' => Employee::query()
                ->orderBy('numero_empleado')
                ->get()
                ->map(fn (Employee $employee): array => [
                    'id' => $employee->id,
                    'label' => trim("{$employee->numero_empleado} — {$employee->nombre_completo}"),
                ])
                ->all(),
            'generarUrl' => route('admin.reportes.generar'),
        ];
    }
}
