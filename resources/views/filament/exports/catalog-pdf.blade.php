<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8px;
            color: #1f2937;
            margin: 16px;
        }
        h1 { font-size: 15px; margin: 0 0 2px; }
        .subtitulo { font-size: 8px; color: #6b7280; margin-bottom: 12px; }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th {
            background: #1d4ed8;
            color: #ffffff;
            text-align: left;
            padding: 5px 4px;
            font-size: 7px;
            text-transform: uppercase;
        }
        td {
            padding: 4px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
            word-break: break-word;
        }
        tr:nth-child(even) td { background: #f9fafb; }
        .vacio { color: #9ca3af; text-align: center; padding: 12px; }
        footer {
            margin-top: 18px;
            font-size: 7px;
            color: #9ca3af;
            text-align: center;
        }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="subtitulo">
        @if (filled($company))
            Cooperativa: {{ $company }} ·
        @endif
        Generado el {{ $generated_at->format('d/m/Y H:i') }} · Total: {{ $total }} registro(s)
    </div>

    <table>
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach (array_values($row) as $cell)
                        <td>{{ filled($cell) ? $cell : '—' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headings) ?: 1 }}" class="vacio">No se encontraron registros para exportar.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <footer>Checador · Reporte generado por el sistema</footer>
</body>
</html>
