<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Días inhábiles</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            color: #1f2937;
            margin: 16px;
        }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .subtitulo { font-size: 9px; color: #6b7280; margin-bottom: 14px; }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th {
            background: #1d4ed8;
            color: #ffffff;
            text-align: left;
            padding: 6px 5px;
            font-size: 8px;
            text-transform: uppercase;
        }
        td {
            padding: 5px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
        }
        tr:nth-child(even) td { background: #f9fafb; }
        .vacio { color: #9ca3af; text-align: center; padding: 12px; }
        footer {
            margin-top: 20px;
            font-size: 7px;
            color: #9ca3af;
            text-align: center;
        }
    </style>
</head>
<body>
    <h1>Días inhábiles</h1>
    <div class="subtitulo">Generado el {{ $generado_en->format('d/m/Y H:i') }} · Total: {{ $records->count() }} registro(s)</div>

    <table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Tipo</th>
                <th>Etiqueta</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $day)
                <tr>
                    <td>{{ $day->fecha?->format('d/m/Y') ?? '—' }}</td>
                    <td>{{ $day->tipo_label }}</td>
                    <td>{{ filled($day->etiqueta) ? $day->etiqueta : '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="vacio">No se encontraron días inhábiles registrados.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <footer>Checador · Reporte generado por el sistema</footer>
</body>
</html>
