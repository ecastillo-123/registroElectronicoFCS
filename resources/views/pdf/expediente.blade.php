<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Expediente de Jornada Laboral</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            color: #073763;
            margin: 18px 20px;
        }
        .doc-header {
            background: #073763;
            color: #ffffff;
            padding: 14px 16px;
            margin-bottom: 14px;
        }
        .doc-header h1 { font-size: 17px; margin: 0 0 3px; }
        .doc-header .subtitle { color: #b9d6ed; font-size: 9px; margin: 0 0 8px; letter-spacing: 0.06em; text-transform: uppercase; }
        .doc-header .folio { color: #ffffff; font-size: 10px; font-weight: bold; }
        .section-title { color: #073763; font-size: 10px; margin: 0 0 6px; text-transform: uppercase; letter-spacing: 0.04em; }
        table { width: 100%; border-collapse: collapse; }
        .meta-table { margin-bottom: 14px; }
        .meta-table td { border: 1px solid #dfe8f1; padding: 6px 8px; vertical-align: top; width: 50%; }
        .meta-table .label { color: #718096; display: block; font-size: 7.5px; text-transform: uppercase; letter-spacing: 0.04em; }
        .meta-table .value { color: #073763; display: block; font-size: 10px; font-weight: bold; margin-top: 2px; }
        .summary-table { margin-bottom: 14px; }
        .summary-table td { background: #eef6ff; border: 1px solid #dfe8f1; padding: 7px 8px; text-align: center; }
        .summary-table .label { color: #718096; display: block; font-size: 7.5px; text-transform: uppercase; letter-spacing: 0.04em; }
        .summary-table .value { color: #1479e9; display: block; font-size: 13px; font-weight: bold; margin-top: 3px; }
        .records-table th { background: #1479e9; border: 1px solid #1479e9; color: #ffffff; font-size: 7.5px; padding: 6px 7px; text-align: left; text-transform: uppercase; letter-spacing: 0.04em; }
        .records-table td { border: 1px solid #dfe8f1; padding: 5px 7px; vertical-align: top; }
        .records-table tr:nth-child(even) td { background: #eef6ff; }
        .event-entrada { color: #16a36b; font-weight: bold; }
        .event-salida { color: #d98a00; font-weight: bold; }
        .state-original { color: #1479e9; }
        .state-corregido { color: #d98a00; font-weight: bold; }
        .classif-ok { color: #16a36b; font-weight: bold; }
        .classif-tarde { color: #c0392b; font-weight: bold; }
        .classif-temprana { color: #d98a00; font-weight: bold; }
        .classif-info { color: #1479e9; }
        .classif-none { color: #718096; }
        .records-empty { color: #718096; text-align: center; }
        .incidencia-si { color: #d98a00; font-weight: bold; }
        .incidencia-none { color: #718096; }
        /* La tabla de incidencias tiene mas columnas que la de registros: se reduce el
           interlineado y el tamano de fuente para que las 8 columnas entren en letter. */
        .incidents-table th { font-size: 6.5px; padding: 5px 4px; }
        .incidents-table td { font-size: 7.5px; padding: 4px 4px; line-height: 1.35; }
        .declaration {
            background: #eef6ff;
            border: 1px solid #dfe8f1;
            color: #27577e;
            font-size: 8px;
            line-height: 1.5;
            margin-top: 14px;
            padding: 9px 10px;
        }
        .doc-footer {
            border-top: 1px solid #dfe8f1;
            color: #718096;
            font-size: 8px;
            line-height: 1.6;
            margin-top: 16px;
            padding-top: 8px;
        }
        .doc-footer strong { color: #073763; }
        .chg-item { background: #f2f8ff; border: 1px solid #d5e7fa; margin-bottom: 8px; padding: 8px 10px; }
        .chg-item-head { color: #718096; font-size: 8px; margin-bottom: 5px; }
        .chg-item-head strong { color: #073763; font-size: 9px; }
        .chg-line { color: #19324d; font-size: 8.5px; margin-top: 2px; }
        .chg-line span { color: #718096; font-size: 7.5px; text-transform: uppercase; letter-spacing: 0.04em; }
        .chg-motivo { color: #27577e; font-size: 8px; margin-top: 4px; }
        .chg-empty { color: #718096; font-size: 8px; }
        .leave-ok { color: #16a36b; font-weight: bold; }
        .leave-warn { color: #d98a00; font-weight: bold; }
        .leave-danger { color: #c0392b; font-weight: bold; }
        .leave-table th { font-size: 7px; }
        .leave-table td { font-size: 8px; }
    </style>
</head>
<body>
    {{-- 1. Encabezado del documento --}}
    <div class="doc-header">
        <h1>Expediente de Jornada Laboral</h1>
        <p class="subtitle">Control · Trazabilidad · Evidencia · Auditoría</p>
        <div class="folio">Folio: {{ $report['folio'] }}</div>
    </div>

    {{-- 2. Datos del colaborador y periodo --}}
    <table class="meta-table">
        <tr>
            <td>
                <span class="label">ID</span>
                <span class="value">{{ $report['employee']->numero_empleado }}</span>
            </td>
            <td>
                <span class="label">Puesto</span>
                <span class="value">{{ $report['employee']->puesto ?? '—' }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="label">Centro de trabajo</span>
                <span class="value">{{ $report['employee']->workCenter?->nombre ?? '—' }}</span>
            </td>
            <td>
                <span class="label">Periodo</span>
                <span class="value">{{ $report['period'] }}</span>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="label">Total de registros</span>
                <span class="value">{{ $report['total'] }}</span>
            </td>
        </tr>
    </table>

    {{-- 3. Resumen de jornada --}}
    <table class="summary-table">
        <tr>
            <td>
                <span class="label">Jornada ordinaria</span>
                <span class="value">{{ $report['summary']['ordinary'] }}</span>
            </td>
            <td>
                <span class="label">Jornada efectiva</span>
                <span class="value">{{ $report['summary']['effective'] }}</span>
            </td>
            <td>
                <span class="label">Extraordinario</span>
                <span class="value">{{ $report['summary']['overtime'] }}</span>
            </td>
            <td>
                <span class="label">Correcciones</span>
                <span class="value">{{ $report['corrections_count'] }}</span>
            </td>
        </tr>
    </table>

    {{-- 4. Registros de jornada --}}
    <p class="section-title">Registros de jornada</p>
    <table class="records-table">
        <thead>
            <tr>
                <th>Fecha / hora</th>
                <th>Evento</th>
                <th>Clasificación horario</th>
                <th>Incidencia</th>
                <th>Origen</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['events'] as $event)
                <tr>
                    <td>{{ $event['date'] }} {{ $event['time'] }}</td>
                    <td class="{{ $event['event'] === 'Entrada' ? 'event-entrada' : 'event-salida' }}">{{ $event['event'] }}</td>
                    {{-- `clasificacion_color` es el token semántico del builder; el PDF lo traduce a su propia paleta. --}}
                    <td class="{{ match ($event['clasificacion_color']) {
                        'is-ok' => 'classif-ok',
                        'is-danger' => 'classif-tarde',
                        'is-warn' => 'classif-temprana',
                        'is-info' => 'classif-info',
                        default => 'classif-none',
                    } }}">{{ $event['clasificacion'] }}</td>
                    <td class="{{ $event['has_incidencia'] ? 'incidencia-si' : 'incidencia-none' }}">{{ $event['incidencia'] }}</td>
                    <td>{{ $event['origin'] }}</td>
                    <td class="{{ $event['is_original'] ? 'state-original' : 'state-corregido' }}">{{ $event['status'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="records-empty">No se encontraron registros de jornada para este periodo.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- 5. Declaración de trazabilidad --}}
    <div class="declaration">
        <strong>Declaración de trazabilidad.</strong> La consulta presenta el registro original y, cuando existen, sus eventos posteriores de corrección y autorización. Esta vista es de solo lectura y está diseñada para facilitar la exhibición de información ante las instancias autorizadas.
    </div>

    <p class="section-title">Histórico de solicitudes de corrección</p>
    @forelse ($report['corrections'] as $correction)
        <div class="chg-item">
            <div class="chg-item-head">
                <strong>Solicitada el {{ $correction['requested_at'] }}</strong>
                — {{ $correction['resolved_label'] }} · Autorizó: {{ $correction['actor'] }}
            </div>
            <div class="chg-line"><span>Tipo:</span> {{ ucfirst($correction['tipo_anterior']) }} &rarr; {{ ucfirst($correction['tipo_nuevo']) }}</div>
            <div class="chg-line"><span>Fecha y hora:</span> {{ $correction['fecha_hora_anterior'] }} &rarr; {{ $correction['fecha_hora_nueva'] }}</div>
            @if (filled($correction['motivo']))
                <div class="chg-motivo">Motivo: {{ $correction['motivo'] }}</div>
            @endif
        </div>
    @empty
        <p class="chg-empty">Sin solicitudes de corrección registradas en el periodo.</p>
    @endforelse

    {{-- 6. Incidencias ligadas a los registros de jornada listados arriba --}}
    <p class="section-title">Incidencias</p>
    <table class="records-table incidents-table">
        <thead>
            <tr>
                <th>Incidencia</th>
                <th>Registro de jornada</th>
                <th>Tipo</th>
                <th>Estado</th>
                <th>Motivo</th>
                <th>Solicitada</th>
                <th>Resuelta</th>
                <th>Autorizó / Solicitó</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['incidents'] as $incident)
                <tr>
                    <td>{{ $incident['id'] }}</td>
                    <td>
                        {{ $incident['check_in_id'] }}
                        @if ($incident['check_in_at'] !== '—')
                            <br>{{ $incident['check_in_at'] }} · {{ $incident['check_in_tipo'] }}
                        @endif
                    </td>
                    <td>{{ $incident['tipo_label'] }}</td>
                    <td class="{{ $incident['estado'] === 'aprobado' ? 'state-original' : ($incident['estado'] === 'pendiente' ? 'state-corregido' : 'classif-tarde') }}">{{ $incident['estado_label'] }}</td>
                    <td>{{ $incident['motivo'] }}</td>
                    <td>{{ $incident['requested_at'] }}</td>
                    <td>{{ $incident['resolved_at'] }}</td>
                    <td>{{ $incident['actor'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="records-empty">No hay incidencias ligadas a los registros de jornada de este periodo.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- 7. Vacaciones y ausencias del colaborador --}}
    <p class="section-title">Vacaciones y ausencias</p>
    <table class="summary-table leave-summary">
        <tr>
            <td>
                <span class="label">Vacaciones por antigüedad</span>
                <span class="value">{{ $report['vacation_summary']['entitled'] }} días</span>
            </td>
            <td>
                <span class="label">Disfrutadas en el ejercicio {{ $report['vacation_summary']['year'] }}</span>
                <span class="value">{{ $report['vacation_summary']['used'] }} días</span>
            </td>
            <td>
                <span class="label">Pendientes de disfrutar</span>
                <span class="value">{{ $report['vacation_summary']['pending'] }} días</span>
            </td>
        </tr>
    </table>
    <table class="records-table leave-table">
        <thead>
            <tr>
                <th>Tipo</th>
                <th>Inicio</th>
                <th>Fin</th>
                <th>Días</th>
                <th>Estatus</th>
                <th>Nota</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['leave_requests'] as $leave)
                <tr>
                    <td>{{ $leave['tipo_label'] }}</td>
                    <td>{{ $leave['fecha_inicio'] }}</td>
                    <td>{{ $leave['fecha_fin'] }}</td>
                    <td>{{ $leave['dias'] }}</td>
                    <td class="{{ match ($leave['estatus']) {
                        'autorizado' => 'leave-ok',
                        'pendiente' => 'leave-warn',
                        default => 'leave-danger',
                    } }}">{{ $leave['estatus_label'] }}</td>
                    <td>{{ filled($leave['nota']) ? $leave['nota'] : '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="records-empty">Sin vacaciones ni ausencias registradas en el periodo.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- 8. Pie del documento --}}
    <div class="doc-footer">
        <strong>Folio de exhibición:</strong> {{ $report['folio'] }}
        · <strong>Generado:</strong> {{ $report['generated_at'] }}
        · <strong>Usuario:</strong> {{ $report['generated_by'] }}
    </div>
</body>
</html>
