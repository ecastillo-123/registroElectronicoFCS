<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\LeaveRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class VacacionesAusenciasPdfController extends Controller
{
    public function show(Request $request): Response
    {
        abort_unless($request->user()?->can('gestionar_incidencias'), 403);

        $rules = [
            'employee_id' => 'nullable|integer|exists:employees,id',
            'tipo' => ['nullable', 'string', Rule::in(array_keys(LeaveRequest::TIPOS))],
            'estatus' => ['nullable', 'string', Rule::in(array_keys(LeaveRequest::ESTATUS))],
            'desde' => 'nullable|date',
            'hasta' => ['nullable', 'date'],
        ];

        if (filled($request->input('desde'))) {
            $rules['hasta'][] = 'after_or_equal:desde';
        }

        $data = $request->validate($rules);

        $records = LeaveRequest::query()
            ->with('employee')
            ->when(filled($data['employee_id'] ?? null), fn ($query) => $query->where('employee_id', $data['employee_id']))
            ->when(filled($data['tipo'] ?? null), fn ($query) => $query->where('tipo', $data['tipo']))
            ->when(filled($data['estatus'] ?? null), fn ($query) => $query->where('estatus', $data['estatus']))
            ->when(filled($data['desde'] ?? null), fn ($query) => $query->whereDate('fecha_inicio', '>=', $data['desde']))
            ->when(filled($data['hasta'] ?? null), fn ($query) => $query->whereDate('fecha_fin', '<=', $data['hasta']))
            ->orderBy('employee_id')
            ->orderByDesc('fecha_inicio')
            ->get();

        $colaborador = filled($data['employee_id'] ?? null)
            ? Employee::find($data['employee_id'])
            : null;

        $pdf = Pdf::loadView('pdf.vacaciones-ausencias', [
            'records' => $records,
            'filtros' => $data,
            'colaborador' => $colaborador,
            'generado_en' => now(),
        ])
            ->setPaper('letter', 'landscape')
            ->output();

        $filename = 'vacaciones-ausencias-'.now()->format('Ymd_His').'.pdf';

        return response($pdf)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="'.$filename.'"');
    }
}
