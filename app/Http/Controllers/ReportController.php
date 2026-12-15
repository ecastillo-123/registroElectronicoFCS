<?php

namespace App\Http\Controllers;

use App\Services\ReportBuilder;
use App\Services\ReportExporter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function generar(Request $request): Response
    {
        $user = $request->user();

        abort_unless($user?->can('ver_reportes') ?? false, 403);

        $data = $request->validate([
            'tipo' => ['required', 'string', Rule::in(array_keys(ReportBuilder::TIPOS))],
            'formato' => ['required', 'string', Rule::in(['excel', 'pdf', 'imprimir'])],
            'modo' => ['nullable', 'string', Rule::in(['periodo', 'fecha'])],
            'fecha' => ['nullable', 'date'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'employee_id' => [
                'nullable',
                'integer',
                Rule::exists((string) config('tenancy.tenant_connection', 'tenant').'.employees', 'id'),
            ],
        ]);

        $tipo = $data['tipo'];

        if ($tipo === 'bitacora') {
            abort_unless($user->can('ver_auditoria'), 403);
        }

        $modo = $data['modo'] ?? 'periodo';

        if ($modo === 'fecha') {
            $fecha = Carbon::parse($data['fecha'] ?? now()->toDateString());
            $desde = $fecha->copy()->startOfDay();
            $hasta = $fecha->copy()->endOfDay();
        } else {
            $desde = Carbon::parse($data['desde'] ?? now()->startOfMonth()->toDateString())->startOfDay();
            $hasta = Carbon::parse($data['hasta'] ?? now()->toDateString())->endOfDay();

            if ($hasta->lt($desde)) {
                [$desde, $hasta] = [$hasta->copy()->startOfDay(), $desde->copy()->endOfDay()];
            }
        }

        $employeeId = filled($data['employee_id'] ?? null) ? (int) $data['employee_id'] : null;

        abort_if($tipo === 'trazabilidad' && $employeeId === null, 422, 'Selecciona un colaborador para la trazabilidad por trabajador.');

        $report = app(ReportBuilder::class)->build($tipo, $desde, $hasta, $employeeId, $user);

        return match ($data['formato']) {
            'excel' => ReportExporter::excel($report),
            'pdf' => ReportExporter::pdf($report),
            'imprimir' => response()->view('reports.reporte', [
                'report' => $report,
                'imprimir' => true,
            ]),
        };
    }
}
