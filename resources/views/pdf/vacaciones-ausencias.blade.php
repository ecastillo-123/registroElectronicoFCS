<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Vacaciones y Ausencias</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8px;
            color: #1f2937;
            margin: 12px;
        }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .subtitulo { font-size: 9px; color: #6b7280; margin-bottom: 12px; }
        .filtros { font-size: 8px; margin-bottom: 10px; color: #374151; }
        .filtros strong { font-weight: bold; }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th {
            background: #1d4ed8;
            color: #ffffff;
            text-align: left;
            padding: 5px 4px;
            font-size: 7.5px;
            text-transform: uppercase;
        }
        td {
            padding: 4px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
        }
        tr:nth-child(even) td { background: #f9fafb; }
        .estatus-autorizado { color: #166534; font-weight: bold; }
        .estatus-rechazado { color: #b91c1c; font-weight: bold; }
        .estatus-pendiente { color: #6b7280; font-weight: bold; }
        .vacio { color: #9ca3af; }
        footer {
            margin-top: 20px;
            font-size: 7px;
            color: #9ca3af;
            text-align: center;
        }
    </style>
</head>
<body>
    <h1>Vacaciones y Ausencias</h1>
    <div class="subtitulo">Generado el {{ $generado_en->format('d/m/Y H:i') }} · Total: {{ $records->count() }} registro(s)<br>Días laborables (excluye fines de semana y festivos del calendario laboral).</div>

    <div class="filtros">
        @if ($colaborador)
            <div>Colaborador: <strong>{{ trim("{$colaborador->numero_empleado} - {$colaborador->nombre_completo}") }}</strong></div>
        @endif
        @if (filled($filtros['tipo'] ?? null))
            <div>Tipo: <strong>{{ \App\Models\LeaveRequest::TIPOS[$filtros['tipo']] ?? $filtros['tipo'] }}</strong></div>
        @endif
        @if (filled($filtros['estatus'] ?? null))
            <div>Estatus: <strong>{{ \App\Models\LeaveRequest::ESTATUS[$filtros['estatus']] ?? $filtros['estatus'] }}</strong></div>
        @endif
        @if (filled($filtros['desde'] ?? null) || filled($filtros['hasta'] ?? null))
            <div>Rango de fechas: <strong>{{ filled($filtros['desde'] ?? null) ? date('d/m/Y', strtotime($filtros['desde'])) : 'Inicio' }}</strong> a <strong>{{ filled($filtros['hasta'] ?? null) ? date('d/m/Y', strtotime($filtros['hasta'])) : 'Fin' }}</strong></div>
        @endif
        @unless ($colaborador || filled($filtros['tipo'] ?? null) || filled($filtros['estatus'] ?? null) || filled($filtros['desde'] ?? null) || filled($filtros['hasta'] ?? null))
            <div>Sin filtros aplicados.</div>
        @endunless
    </div>

    <table>
        <thead>
            <tr>
                <th>Colaborador</th>
                <th>No. colaborador</th>
                <th>Tipo</th>
                <th>Inicio</th>
                <th>Fin</th>
                <th>Días</th>
                <th>Estatus</th>
                <th>Nota / Comentario</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $record)
                <tr>
                    <td>{{ $record->employee?->nombre_completo ?? '—' }}</td>
                    <td>{{ $record->employee?->numero_empleado ?? '—' }}</td>
                    <td>{{ $record->tipo_label }}</td>
                    <td>{{ $record->fecha_inicio?->format('d/m/Y') ?? '—' }}</td>
                    <td>{{ $record->fecha_fin?->format('d/m/Y') ?? '—' }}</td>
                    <td>{{ $record->dias }}</td>
                    <td class="estatus-{{ $record->estatus }}">{{ $record->estatus_label }}</td>
                    <td>{{ $record->nota ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="vacio">Sin registros</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <footer>Checador · Reporte generado el {{ $generado_en->format('d/m/Y H:i') }}</footer>
</body>
</html>
