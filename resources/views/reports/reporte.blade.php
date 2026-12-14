<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $report['titulo'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 8px;
            color: #1f2937;
            margin: 12px;
        }
        .doc-header {
            border-bottom: 3px solid #1479e9;
            margin-bottom: 12px;
            padding-bottom: 8px;
        }
        h1 { font-size: 16px; margin: 0 0 2px; color: #073763; }
        .subtitulo { font-size: 9px; color: #6b7280; }
        .filtros { font-size: 8px; margin: 8px 0 10px; color: #374151; }
        .filtros strong { font-weight: bold; }
        .resumen { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .resumen td {
            background: #eef6ff;
            border: 1px solid #dfe8f1;
            padding: 5px 8px;
            text-align: center;
            width: 20%;
        }
        .resumen .label { color: #718096; display: block; font-size: 7px; text-transform: uppercase; letter-spacing: 0.04em; }
        .resumen .value { color: #1479e9; display: block; font-size: 12px; font-weight: bold; margin-top: 2px; }
        table.datos { width: 100%; border-collapse: collapse; }
        table.datos th {
            background: #1479e9;
            border: 1px solid #1479e9;
            color: #ffffff;
            font-size: 7px;
            padding: 5px 4px;
            text-align: left;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        table.datos td {
            border: 1px solid #dfe8f1;
            padding: 4px;
            vertical-align: top;
            font-size: 7.5px;
        }
        table.datos tr:nth-child(even) td { background: #f5f9ff; }
        .vacio { color: #9ca3af; text-align: center; padding: 14px; }
        .declaration {
            background: #eef6ff;
            border: 1px solid #dfe8f1;
            color: #27577e;
            font-size: 7.5px;
            line-height: 1.5;
            margin-top: 12px;
            padding: 8px 10px;
        }
        footer {
            margin-top: 16px;
            font-size: 7px;
            color: #9ca3af;
            text-align: center;
        }
        .no-print { text-align: right; margin-bottom: 10px; }
        .no-print button {
            background: #1479e9;
            border: 0;
            border-radius: 6px;
            color: #fff;
            cursor: pointer;
            font: inherit;
            font-size: 11px;
            font-weight: bold;
            padding: 8px 16px;
        }
        @media print {
            body { margin: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    @if ($imprimir ?? false)
        <div class="no-print">
            <button type="button" onclick="window.print()">Imprimir</button>
        </div>
    @endif

    <div class="doc-header">
        <h1>{{ $report['titulo'] }}</h1>
        <div class="subtitulo">Sistema de Gestión y Registro Electrónico de la Jornada Laboral · Evidencias</div>
    </div>

    <div class="filtros">
        <div>Periodo: <strong>{{ $report['periodo'] }}</strong></div>
        @if (filled($report['colaborador'] ?? null))
            <div>Colaborador: <strong>{{ $report['colaborador'] }}</strong></div>
        @endif
        <div>Generado: <strong>{{ now()->format('d/m/Y H:i') }}</strong> · Total: <strong>{{ count($report['filas']) }}</strong> registro(s)</div>
    </div>

    @if (filled($report['resumen'] ?? []))
        <table class="resumen">
            <tr>
                @foreach ($report['resumen'] as $item)
                    <td>
                        <span class="label">{{ $item['label'] }}</span>
                        <span class="value">{{ $item['value'] }}</span>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    <table class="datos">
        <thead>
            <tr>
                @foreach ($report['columnas'] as $column)
                    <th>{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($report['filas'] as $fila)
                <tr>
                    @foreach ($report['columnas'] as $column)
                        <td>{{ $fila[$column['key']] ?? '—' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td class="vacio" colspan="{{ count($report['columnas']) }}">Sin registros en el periodo seleccionado.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="declaration">
        <strong>Declaración de trazabilidad.</strong> El presente reporte se genera a partir de los registros electrónicos de jornada y sus eventos de evidencia. La información es de solo lectura y conserva el origen de cada dato para su exhibición ante las instancias autorizadas.
    </div>

    <footer>
        {{ $report['titulo'] }} · Generado el {{ now()->format('d/m/Y H:i:s') }}
    </footer>

    @if ($imprimir ?? false)
        <script>
            window.addEventListener('load', function () {
                window.print();
            });
        </script>
    @endif
</body>
</html>
