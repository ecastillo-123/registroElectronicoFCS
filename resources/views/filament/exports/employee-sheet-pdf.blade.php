<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $sheet['title'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8px;
            color: #1f2937;
            margin: 12px;
        }
        h1 { font-size: 16px; margin: 0 0 2px; color: #073763; }
        .subtitulo { font-size: 8px; color: #6b7280; margin-bottom: 10px; }
        h2 {
            background: linear-gradient(90deg, #073763 0%, #1D4ED8 100%);
            color: #ffffff;
            font-size: 9px;
            margin: 12px 0 0;
            padding: 5px 8px;
            text-transform: uppercase;
        }
        h2 span { font-weight: normal; font-size: 7.5px; }
        p.leyenda { color: #6b7280; font-size: 7px; font-style: italic; margin: 4px 0 6px; }
        table { border-collapse: collapse; width: 100%; }
        .ficha th {
            background: #EEF6FF;
            color: #073763;
            font-size: 7px;
            padding: 4px 6px;
            text-align: left;
            width: 15%;
        }
        .ficha td { border-bottom: 1px solid #dfe8f1; font-size: 7.5px; padding: 4px 6px; }
        .ficha tr:nth-child(even) td { background: #F8FBFF; }
        .horario th {
            background: #1D4ED8;
            color: #ffffff;
            font-size: 6.8px;
            padding: 4px 3px;
            text-align: center;
            text-transform: uppercase;
        }
        .horario td { border-bottom: 1px solid #dfe8f1; font-size: 7px; padding: 3px 3px; text-align: center; }
        .horario td:first-child { color: #073763; font-weight: bold; text-align: left; }
        .horario tr:nth-child(even) td { background: #F5F9FF; }
        .horario .total-label { background: #EEF6FF; color: #073763; font-size: 7px; font-weight: bold; padding: 5px; text-align: right; }
        .horario .total-value { background: #EEF6FF; color: #1E40AF; font-size: 8px; font-weight: bold; padding: 5px; text-align: center; }
        .total-note { font-weight: normal; opacity: .85; }
        .maternidad th { background: #EEF6FF; color: #073763; font-size: 7px; padding: 4px 6px; text-align: left; width: 24%; }
        .maternidad td { border-bottom: 1px solid #dfe8f1; font-size: 7.5px; padding: 4px 6px; }
        .maternidad tr:nth-child(even) td { background: #F8FBFF; }
        footer { margin-top: 14px; font-size: 6.5px; color: #9ca3af; text-align: center; }
    </style>
</head>
<body>
    <h1>{{ $sheet['title'] }}</h1>
    <div class="subtitulo">
        @if (filled($sheet['company']))
            Cooperativa: <strong>{{ $sheet['company'] }}</strong> ·
        @endif
        Generado el {{ $sheet['generated_at']->format('d/m/Y H:i') }}
    </div>

    <h2>Ficha del colaborador</h2>
    <table class="ficha">
        @foreach (array_chunk($sheet['ficha'], 2) as $pair)
            <tr>
                @foreach ($pair as $item)
                    <th>{{ $item['label'] }}</th>
                    <td>{{ filled($item['value']) ? $item['value'] : '—' }}</td>
                @endforeach
                @if (count($pair) === 1)
                    <th></th><td></td>
                @endif
            </tr>
        @endforeach
    </table>

    <h2>Horario pactado</h2>
    <p class="leyenda">Existe convenio de distribución de la jornada semanal (arts. 58 segundo párrafo, y 59 LFT) que permite exceder la jornada diaria legal sin rebasar las 46 hrs. (que de acuerdo al año cambie las horas de la jornada hasta llegar al 2030.)</p>
    <table class="horario">
        <thead>
            <tr>
                <th>Día</th>
                <th>Labora</th>
                <th>Modalidad</th>
                <th>Entrada</th>
                <th>Salida</th>
                <th>Interrup. Inicio</th>
                <th>Interrup. Fin</th>
                <th>¿Puede Salir?</th>
                <th>Reposo (min)</th>
                <th>Efectivas</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sheet['horario'] as $row)
                <tr>
                    <td>{{ $row['dia'] }}</td>
                    <td>{{ $row['labora'] }}</td>
                    <td>{{ $row['modalidad'] }}</td>
                    <td>{{ $row['entrada'] }}</td>
                    <td>{{ $row['salida'] }}</td>
                    <td>{{ $row['interrupcion_inicio'] }}</td>
                    <td>{{ $row['interrupcion_fin'] }}</td>
                    <td>{{ $row['puede_salir'] }}</td>
                    <td>{{ $row['reposo_minutos'] }}</td>
                    <td>{{ $row['efectivas'] }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="8" class="total-label">Jornada ordinaria semanal pactada <span class="total-note">(*Interrupción computada por no poder salir, art. 64 LFT)</span></td>
                <td colspan="2" class="total-value">{{ $sheet['total_semanal'] }}</td>
            </tr>
        </tfoot>
    </table>

    @if ($sheet['maternidad'] !== [])
        <h2>Maternidad, lactancia y protección <span>(Art.166 y 170 LFT)</span></h2>
        <table class="maternidad">
            @foreach (array_chunk($sheet['maternidad'], 2) as $pair)
                <tr>
                    @foreach ($pair as $item)
                        <th>{{ $item['label'] }}</th>
                        <td>{{ filled($item['value']) ? $item['value'] : '—' }}</td>
                    @endforeach
                    @if (count($pair) === 1)
                        <th></th><td></td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    @if ($sheet['paternidad'] !== [])
        <h2>Permiso de paternidad</h2>
        <table class="maternidad">
            @foreach ($sheet['paternidad'] as $item)
                <tr>
                    <th>{{ $item['label'] }}</th>
                    <td>{{ filled($item['value']) ? $item['value'] : '—' }}</td>
                    <td style="border:none; font-size:7px; color:#6b7280;">(5 días, por nacimiento o adopción)</td>
                </tr>
            @endforeach
        </table>
    @endif

    <footer>Checador · Ficha generada por el sistema</footer>
</body>
</html>
