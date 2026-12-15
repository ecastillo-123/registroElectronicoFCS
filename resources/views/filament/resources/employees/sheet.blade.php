@php
    use App\Filament\Resources\Employees\Schemas\EmployeeForm;
    use App\Services\EmployeeSchedule;

    $horario = EmployeeSchedule::normalize($get('horario_pactado'));
    $sexo = $get('sexo');
    $totalMinutos = EmployeeSchedule::totalMinutes($horario);
    $sucursales = \App\Models\WorkCenter::query()->orderBy('nombre')->get();
    $errorPara = fn (string $field): ?string => $errors->first('data.'.$field) ?: $errors->first($field);
    $dateValue = function (mixed $value): string {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return filled($value) ? substr((string) $value, 0, 10) : '';
    };
    $clockIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
    $calendarIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>';
@endphp

<div class="emp-sheet">
    <style>
        .emp-sheet {
            --emp-navy: #073763;
            --emp-blue: #1D4ED8;
            --emp-blue-dark: #1E40AF;
            --emp-ink: #0F172A;
            --emp-muted: #64748B;
            --emp-border: #CBD5E1;
            --emp-soft: #F4F8FE;
            color: var(--emp-ink);
            display: grid;
            gap: 1.25rem;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            width: 100%;
        }
        html.dark .emp-sheet {
            --emp-ink: #E2E8F0;
            --emp-muted: #94A3B8;
            --emp-border: #374151;
            --emp-soft: #111827;
        }
        .emp-sheet-card {
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
            border: 1px solid #dee9fb;
            border-radius: .9rem;
            box-shadow: 0 10px 30px -18px rgba(29, 78, 216, .35);
            overflow: hidden;
        }
        html.dark .emp-sheet-card { background: linear-gradient(180deg, #1f2937 0%, #111827 100%); border-color: rgba(59, 130, 246, .3); }
        .emp-section-title {
            background: linear-gradient(90deg, #073763 0%, #1D4ED8 100%);
            color: #ffffff;
            font-size: .86rem;
            font-weight: 800;
            letter-spacing: .06em;
            padding: .7rem 1rem;
            text-transform: uppercase;
        }
        .emp-section-article { font-weight: 600; opacity: .88; }
        .emp-section-body { padding: 1rem; }
        .emp-legend {
            color: var(--emp-muted);
            font-size: .78rem;
            font-style: italic;
            line-height: 1.45;
            margin: 0 0 .8rem;
        }
        .emp-table { border-collapse: collapse; table-layout: auto; width: 100%; }
        .emp-table th, .emp-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: .45rem .55rem;
            text-align: left;
            vertical-align: top;
        }
        html.dark .emp-table th, html.dark .emp-table td { border-color: #374151; }
        .emp-ficha th {
            background: var(--emp-soft);
            color: var(--emp-navy);
            font-size: .78rem;
            font-weight: 700;
            white-space: nowrap;
            width: 17%;
        }
        html.dark .emp-ficha th { color: #BFDBFE; }
        .emp-ficha td { width: 33%; }
        .emp-req { color: #DC2626; }
        .emp-input {
            background: #ffffff;
            border: 1px solid var(--emp-border);
            border-radius: .45rem;
            color: var(--emp-ink);
            font-family: inherit;
            font-size: .84rem;
            min-height: 2.1rem;
            padding: .35rem .5rem;
            width: 100%;
        }
        html.dark .emp-input { background: #0B1220; }
        .emp-input:focus { border-color: var(--emp-blue); box-shadow: 0 0 0 2px rgba(29, 78, 216, .15); outline: none; }
        .emp-select { appearance: auto; }
        .emp-check {
            appearance: none;
            -webkit-appearance: none;
            background: #ffffff;
            border: 2px solid #94A3B8;
            border-radius: .3rem;
            cursor: pointer;
            display: inline-grid;
            flex: 0 0 auto;
            height: 1.15rem;
            margin: 0;
            place-content: center;
            position: relative;
            vertical-align: middle;
            width: 1.15rem;
        }
        html.dark .emp-check { background: #0B1220; }
        .emp-check:checked {
            background: var(--emp-blue);
            border-color: var(--emp-blue);
        }
        .emp-check:checked::after {
            border: solid #ffffff;
            border-width: 0 2.5px 2.5px 0;
            content: "";
            height: .62rem;
            left: .35rem;
            position: absolute;
            top: .12rem;
            transform: rotate(45deg);
            width: .32rem;
        }
        .emp-option {
            align-items: center;
            display: inline-flex;
            gap: .4rem;
            margin: 0 .9rem .35rem 0;
            white-space: nowrap;
        }
        .emp-option-stack { display: grid; gap: .4rem; }
        .emp-option-stack .emp-option { margin-right: 0; white-space: normal; }
        .emp-option label { cursor: pointer; font-size: .82rem; }
        .emp-error { color: #B91C1C; display: block; font-size: .72rem; margin-top: .25rem; }
        .emp-ficha td .emp-option { margin-bottom: 0; }
        .emp-schedule-wrap { overflow-x: auto; padding: 0 1rem 1rem; }
        .emp-schedule { min-width: 1180px; }
        .emp-schedule th {
            background: #EAF2FE;
            color: var(--emp-navy);
            font-size: .68rem;
            font-weight: 800;
            line-height: 1.2;
            padding: .45rem .3rem;
            text-align: center;
            text-transform: uppercase;
            vertical-align: middle;
        }
        html.dark .emp-schedule th { background: #1E3A8A; color: #E0EDFF; }
        .emp-schedule td { padding: .3rem; vertical-align: middle; }
        .emp-day { color: var(--emp-navy); font-size: .8rem; font-weight: 700; white-space: nowrap; }
        html.dark .emp-day { color: #BFDBFE; }
        .emp-table td.emp-center,
        .emp-schedule td.emp-center { text-align: center; vertical-align: middle; }
        .emp-schedule td.emp-center .emp-check { margin-left: auto; margin-right: auto; }
        .emp-schedule .emp-input { font-size: .76rem; min-height: 1.9rem; padding: .25rem .3rem; }
        .emp-schedule .emp-min { text-align: center; width: 4.5rem; }
        .emp-effective {
            background: #EFF6FF;
            border-radius: .35rem;
            color: var(--emp-blue-dark);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: .8rem;
            font-weight: 800;
            text-align: center;
            white-space: nowrap;
        }
        html.dark .emp-effective { background: rgba(37, 99, 235, .25); color: #BFDBFE; }
        .emp-time-wrap, .emp-date-wrap { align-items: center; display: flex; min-width: 6.6rem; position: relative; }
        .emp-time-text { padding-right: 1.75rem; }
        .emp-time-native {
            height: 1px;
            opacity: 0;
            pointer-events: none;
            position: absolute;
            right: 1.5rem;
            top: 50%;
            width: 1px;
        }
        .emp-date-input { padding-right: 1.75rem; }
        input[type="date"]::-webkit-calendar-picker-indicator { opacity: 0; }
        .emp-picker-btn {
            align-items: center;
            background: transparent;
            border: 0;
            color: var(--emp-blue);
            cursor: pointer;
            display: inline-flex;
            height: 1.75rem;
            justify-content: center;
            position: absolute;
            right: .15rem;
            top: 50%;
            transform: translateY(-50%);
            width: 1.75rem;
        }
        .emp-picker-btn svg { height: 1rem; width: 1rem; }
        .emp-total-label {
            background: var(--emp-soft);
            color: var(--emp-navy);
            font-size: .76rem;
            font-weight: 700;
            text-align: right;
        }
        html.dark .emp-total-label { color: #BFDBFE; }
        .emp-total-note { font-weight: 500; opacity: .85; }
        .emp-total-value {
            color: var(--emp-blue-dark);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: .9rem;
            font-weight: 800;
            text-align: center;
            white-space: nowrap;
        }
        html.dark .emp-total-value { color: #93C5FD; }
        .emp-subsection { margin-top: .8rem; }
        .emp-subsection th { width: 20%; }
        .emp-danger-note { font-size: .78rem; line-height: 1.4; }
        @media (max-width: 900px) {
            .emp-ficha th { white-space: normal; }
            .emp-ficha td { width: auto; }
        }
        @media print {
            html, body { background: #ffffff !important; }
            .fi-sidebar, .fi-topbar, .fi-page-header-main-ctn, .fi-form-actions, .fi-sc-actions, .fi-ac, .emp-picker-btn { display: none !important; }
            .fi-main, .fi-main-ctn, .fi-page, .fi-page-content { margin: 0 !important; max-width: none !important; padding: 0 !important; }
            .emp-sheet { gap: .6rem; }
            .emp-sheet-card { break-inside: avoid; box-shadow: none; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>

    <div class="emp-sheet-card">
        <div class="emp-section-title">Ficha del colaborador</div>
        <div class="emp-section-body" style="padding-bottom: .25rem;">
            <table class="emp-table emp-ficha">
                <tbody>
                    <tr>
                        <th>Número de Colaborador <span class="emp-req">*</span></th>
                        <td>
                            <input type="text" class="emp-input" wire:model.blur="data.numero_empleado" value="{{ $get('numero_empleado') }}" maxlength="50" autocomplete="off" />
                            @if ($errorPara('numero_empleado')) <span class="emp-error">{{ $errorPara('numero_empleado') }}</span> @endif
                        </td>
                        <th>Nombre <span class="emp-req">*</span></th>
                        <td>
                            <input type="text" class="emp-input" wire:model.blur="data.nombre" value="{{ $get('nombre') }}" maxlength="255" autocomplete="off" />
                            @if ($errorPara('nombre')) <span class="emp-error">{{ $errorPara('nombre') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Primer Apellido <span class="emp-req">*</span></th>
                        <td>
                            <input type="text" class="emp-input" wire:model.blur="data.apellido_paterno" value="{{ $get('apellido_paterno') }}" maxlength="255" autocomplete="off" />
                            @if ($errorPara('apellido_paterno')) <span class="emp-error">{{ $errorPara('apellido_paterno') }}</span> @endif
                        </td>
                        <th>Segundo Apellido</th>
                        <td>
                            <input type="text" class="emp-input" wire:model.blur="data.apellido_materno" value="{{ $get('apellido_materno') }}" maxlength="255" autocomplete="off" />
                            @if ($errorPara('apellido_materno')) <span class="emp-error">{{ $errorPara('apellido_materno') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>RFC</th>
                        <td>
                            <input type="text" class="emp-input" wire:model.blur="data.rfc" value="{{ $get('rfc') }}" maxlength="13" autocomplete="off" style="text-transform: uppercase;" />
                            @if ($errorPara('rfc')) <span class="emp-error">{{ $errorPara('rfc') }}</span> @endif
                        </td>
                        <th>CURP</th>
                        <td>
                            <input type="text" class="emp-input" wire:model.blur="data.curp" value="{{ $get('curp') }}" maxlength="18" autocomplete="off" style="text-transform: uppercase;" />
                            @if ($errorPara('curp')) <span class="emp-error">{{ $errorPara('curp') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Sexo</th>
                        <td>
                            <div class="emp-option">
                                <input type="radio" id="emp-sexo-hombre" name="emp-sexo" class="emp-check" value="hombre" wire:model="data.sexo" onchange="toggleSexoSections()" @checked($sexo === 'hombre') />
                                <label for="emp-sexo-hombre">Hombre</label>
                            </div>
                            <div class="emp-option">
                                <input type="radio" id="emp-sexo-mujer" name="emp-sexo" class="emp-check" value="mujer" wire:model="data.sexo" onchange="toggleSexoSections()" @checked($sexo === 'mujer') />
                                <label for="emp-sexo-mujer">Mujer</label>
                            </div>
                            @if ($errorPara('sexo')) <span class="emp-error">{{ $errorPara('sexo') }}</span> @endif
                        </td>
                        <th>Número de Celular</th>
                        <td>
                            <input type="tel" class="emp-input" wire:model.blur="data.telefono" value="{{ $get('telefono') }}" maxlength="50" autocomplete="off" />
                            @if ($errorPara('telefono')) <span class="emp-error">{{ $errorPara('telefono') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Correo electrónico</th>
                        <td>
                            <input type="email" class="emp-input" wire:model.blur="data.email" value="{{ $get('email') }}" maxlength="255" autocomplete="off" />
                            @if ($errorPara('email')) <span class="emp-error">{{ $errorPara('email') }}</span> @endif
                        </td>
                        <th>Sucursal</th>
                        <td>
                            <select class="emp-input emp-select" wire:model="data.work_center_id">
                                <option value="">Selecciona una sucursal</option>
                                @foreach ($sucursales as $sucursal)
                                    <option value="{{ $sucursal->id }}" @selected((string) $get('work_center_id') === (string) $sucursal->id)>{{ $sucursal->nombre }}</option>
                                @endforeach
                            </select>
                            @if ($errorPara('work_center_id')) <span class="emp-error">{{ $errorPara('work_center_id') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Área</th>
                        <td>
                            <input type="text" class="emp-input" wire:model.blur="data.area" value="{{ $get('area') }}" maxlength="150" autocomplete="off" />
                            @if ($errorPara('area')) <span class="emp-error">{{ $errorPara('area') }}</span> @endif
                        </td>
                        <th>Departamento</th>
                        <td>
                            <input type="text" class="emp-input" wire:model.blur="data.departamento" value="{{ $get('departamento') }}" maxlength="150" autocomplete="off" />
                            @if ($errorPara('departamento')) <span class="emp-error">{{ $errorPara('departamento') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Puesto</th>
                        <td>
                            <input type="text" class="emp-input" wire:model.blur="data.puesto" value="{{ $get('puesto') }}" maxlength="150" autocomplete="off" />
                            @if ($errorPara('puesto')) <span class="emp-error">{{ $errorPara('puesto') }}</span> @endif
                        </td>
                        <th>Fecha de Ingreso</th>
                        <td>
                            <div class="emp-date-wrap">
                                <input type="date" class="emp-input emp-date-input" wire:model="data.fecha_ingreso" value="{{ $dateValue($get('fecha_ingreso')) }}" />
                                <button type="button" class="emp-picker-btn" onclick="abrirSelector(this)" aria-label="Seleccionar fecha de ingreso">{!! $calendarIcon !!}</button>
                            </div>
                            @if ($errorPara('fecha_ingreso')) <span class="emp-error">{{ $errorPara('fecha_ingreso') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Salario diario</th>
                        <td>
                            <input type="number" class="emp-input" min="0" step="0.01" wire:model.blur="data.salario_diario" value="{{ $get('salario_diario') }}" />
                            @if ($errorPara('salario_diario')) <span class="emp-error">{{ $errorPara('salario_diario') }}</span> @endif
                        </td>
                        <th>Zona salarial</th>
                        <td>
                            @foreach (EmployeeForm::ZONA_SALARIAL_OPTIONS as $value => $label)
                                <div class="emp-option">
                                    <input type="radio" id="emp-zona-{{ $value }}" name="emp-zona-salarial" class="emp-check" value="{{ $value }}" wire:model="data.zona_salarial" @checked($get('zona_salarial') === $value) />
                                    <label for="emp-zona-{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                            @if ($errorPara('zona_salarial')) <span class="emp-error">{{ $errorPara('zona_salarial') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Edad / Condición</th>
                        <td colspan="3">
                            @foreach (EmployeeForm::EDAD_CONDICION_OPTIONS as $value => $label)
                                <div class="emp-option">
                                    <input type="radio" id="emp-edad-{{ $value }}" name="emp-edad-condicion" class="emp-check" value="{{ $value }}" wire:model="data.edad_condicion" @checked($get('edad_condicion') === $value) />
                                    <label for="emp-edad-{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                            @if ($errorPara('edad_condicion')) <span class="emp-error">{{ $errorPara('edad_condicion') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Jornada</th>
                        <td colspan="3">
                            @foreach (EmployeeSchedule::JORNADAS as $value => $label)
                                <div class="emp-option">
                                    <input type="radio" id="emp-jornada-{{ $value }}" name="emp-jornada" class="emp-check" value="{{ $value }}" wire:model="data.jornada_pactada" @checked($get('jornada_pactada') === $value) />
                                    <label for="emp-jornada-{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                            @if ($errorPara('jornada_pactada')) <span class="emp-error">{{ $errorPara('jornada_pactada') }}</span> @endif
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="emp-sheet-card">
        <div class="emp-section-title">Horario pactado</div>
        <div class="emp-section-body" style="padding-bottom: .25rem;">
            <p class="emp-legend">
                Existe convenio de distribución de la jornada semanal (arts. 58 segundo párrafo, y 59 LFT) que permite exceder la jornada diaria legal sin rebasar las 46 hrs. (que de acuerdo al año cambie las horas de la jornada hasta llegar al 2030.)
            </p>
        </div>

        <div class="emp-schedule-wrap">
            <table class="emp-table emp-schedule" id="horario-pactado-table">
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
                    @foreach (EmployeeSchedule::DAYS as $dayKey => $dayLabel)
                        @php $row = $horario[$dayKey] ?? EmployeeSchedule::emptyDay(); @endphp
                        <tr data-day="{{ $dayKey }}">
                            <td class="emp-day">{{ $dayLabel }}</td>
                            <td class="emp-center">
                                <input type="checkbox" class="emp-check" data-role="labora" wire:model="data.horario_pactado.{{ $dayKey }}.labora" onchange="recalcularHorario()" @checked(! empty($row['labora'])) />
                            </td>
                            <td>
                                <select class="emp-input emp-select" wire:model="data.horario_pactado.{{ $dayKey }}.modalidad">
                                    <option value="">—</option>
                                    @foreach (EmployeeSchedule::MODALIDADES as $value => $label)
                                        <option value="{{ $value }}" @selected(($row['modalidad'] ?? null) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>
                            @foreach (['entrada' => 'Entrada', 'salida' => 'Salida', 'interrupcion_inicio' => 'Interrup. Inicio', 'interrupcion_fin' => 'Interrup. Fin'] as $field => $label)
                                <td>
                                    <div class="emp-time-wrap">
                                        <input
                                            type="text"
                                            inputmode="numeric"
                                            maxlength="5"
                                            placeholder="HH:MM"
                                            class="emp-input emp-time-text"
                                            data-time-field="{{ $field }}"
                                            wire:model="data.horario_pactado.{{ $dayKey }}.{{ $field }}"
                                            value="{{ $row[$field] ?? '' }}"
                                            oninput="recalcularHorario()"
                                            onblur="normalizarTiempo(this)"
                                        />
                                        <input type="time" class="emp-time-native" aria-hidden="true" tabindex="-1" onchange="aplicarReloj(this)" />
                                        <button type="button" class="emp-picker-btn" onclick="abrirSelector(this)" aria-label="Seleccionar {{ strtolower($label) }}">{!! $clockIcon !!}</button>
                                    </div>
                                </td>
                            @endforeach
                            <td class="emp-center">
                                <input type="checkbox" class="emp-check" data-role="puede_salir" wire:model="data.horario_pactado.{{ $dayKey }}.puede_salir" onchange="recalcularHorario()" @checked(! empty($row['puede_salir'])) />
                            </td>
                            <td>
                                <input type="number" min="0" step="1" class="emp-input emp-min" data-role="reposo" wire:model="data.horario_pactado.{{ $dayKey }}.reposo_minutos" value="{{ $row['reposo_minutos'] ?? 0 }}" oninput="recalcularHorario()" onchange="recalcularHorario()" />
                            </td>
                            <td class="emp-effective" data-efectivas="{{ $dayKey }}">{{ EmployeeSchedule::formatMinutes((int) ($row['efectivas_minutos'] ?? 0)) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="8" class="emp-total-label">
                            Jornada ordinaria semanal pactada
                            <span class="emp-total-note">(*Interrupción computada por no poder salir, art. 64 LFT)</span>
                        </td>
                        <td colspan="2" class="emp-total-value" data-total-jornada>{{ EmployeeSchedule::formatMinutes($totalMinutos) }} hrs</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="emp-sheet-card" id="emp-maternidad-section" data-sexo-section="mujer" style="{{ $sexo === 'mujer' ? '' : 'display: none;' }}">
        <div class="emp-section-title">Maternidad, lactancia y protección <span class="emp-section-article">(Art.166 y 170 LFT)</span></div>
        <div class="emp-section-body">
            <table class="emp-table emp-ficha">
                <tbody>
                    <tr>
                        <th>Estado de gestación</th>
                        <td>
                            @foreach (EmployeeForm::ESTADO_GESTACION_OPTIONS as $value => $label)
                                <div class="emp-option">
                                    <input type="radio" id="emp-gestacion-{{ $value }}" name="emp-estado-gestacion" class="emp-check" value="{{ $value }}" wire:model="data.estado_gestacion" @checked($get('estado_gestacion') === $value) />
                                    <label for="emp-gestacion-{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                            @if ($errorPara('estado_gestacion')) <span class="emp-error">{{ $errorPara('estado_gestacion') }}</span> @endif
                        </td>
                        <th>Fecha probable de parto</th>
                        <td>
                            <div class="emp-date-wrap">
                                <input type="date" class="emp-input emp-date-input" wire:model="data.fecha_probable_parto" value="{{ $dateValue($get('fecha_probable_parto')) }}" />
                                <button type="button" class="emp-picker-btn" onclick="abrirSelector(this)" aria-label="Seleccionar fecha probable de parto">{!! $calendarIcon !!}</button>
                            </div>
                            @if ($errorPara('fecha_probable_parto')) <span class="emp-error">{{ $errorPara('fecha_probable_parto') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Fecha real de parto</th>
                        <td>
                            <div class="emp-date-wrap">
                                <input type="date" class="emp-input emp-date-input" wire:model="data.fecha_real_parto" value="{{ $dateValue($get('fecha_real_parto')) }}" />
                                <button type="button" class="emp-picker-btn" onclick="abrirSelector(this)" aria-label="Seleccionar fecha real de parto">{!! $calendarIcon !!}</button>
                            </div>
                            @if ($errorPara('fecha_real_parto')) <span class="emp-error">{{ $errorPara('fecha_real_parto') }}</span> @endif
                        </td>
                        <th>Semanas prenatales transferidas (0-4)</th>
                        <td>
                            <select class="emp-input emp-select" wire:model="data.semanas_prenatales_transferidas">
                                <option value="">Selecciona</option>
                                @foreach (range(0, 4) as $week)
                                    <option value="{{ $week }}" @selected((string) $get('semanas_prenatales_transferidas') === (string) $week)>{{ $week }}</option>
                                @endforeach
                            </select>
                            @if ($errorPara('semanas_prenatales_transferidas')) <span class="emp-error">{{ $errorPara('semanas_prenatales_transferidas') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Tipo de licencia</th>
                        <td colspan="3">
                            <div class="emp-option-stack">
                                @foreach (EmployeeForm::TIPO_LICENCIA_OPTIONS as $value => $label)
                                    <div class="emp-option">
                                        <input type="radio" id="emp-licencia-{{ $value }}" name="emp-tipo-licencia" class="emp-check" value="{{ $value }}" wire:model="data.tipo_licencia" @checked($get('tipo_licencia') === $value) />
                                        <label for="emp-licencia-{{ $value }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                            </div>
                            @if ($errorPara('tipo_licencia')) <span class="emp-error">{{ $errorPara('tipo_licencia') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Lactancia: (6 meses)</th>
                        <td>
                            <div class="emp-date-wrap">
                                <input type="date" class="emp-input emp-date-input" wire:model="data.fecha_lactancia" value="{{ $dateValue($get('fecha_lactancia')) }}" />
                                <button type="button" class="emp-picker-btn" onclick="abrirSelector(this)" aria-label="Seleccionar fecha de lactancia">{!! $calendarIcon !!}</button>
                            </div>
                            @if ($errorPara('fecha_lactancia')) <span class="emp-error">{{ $errorPara('fecha_lactancia') }}</span> @endif
                        </td>
                        <th>Adopción (6 semanas a partir del día que reciben al menor)</th>
                        <td>
                            <div class="emp-date-wrap">
                                <input type="date" class="emp-input emp-date-input" wire:model="data.fecha_adopcion" value="{{ $dateValue($get('fecha_adopcion')) }}" />
                                <button type="button" class="emp-picker-btn" onclick="abrirSelector(this)" aria-label="Seleccionar fecha de adopción">{!! $calendarIcon !!}</button>
                            </div>
                            @if ($errorPara('fecha_adopcion')) <span class="emp-error">{{ $errorPara('fecha_adopcion') }}</span> @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Protección especial</th>
                        <td colspan="3">
                            <div class="emp-option" style="white-space: normal; align-items: flex-start;">
                                <input type="checkbox" id="emp-peligro-salud" class="emp-check" wire:model="data.peligro_salud" @checked((bool) $get('peligro_salud')) style="margin-top: .15rem;" />
                                <label for="emp-peligro-salud" class="emp-danger-note">
                                    Existe peligro para la salud de la trabajadora o de su hijo (art. 166 LFT): Se prohíben horas extraordinarias, trabajo nocturno industrial y labores después de las 22:00 hrs. en comercio o servicios.
                                </label>
                            </div>
                            @if ($errorPara('peligro_salud')) <span class="emp-error">{{ $errorPara('peligro_salud') }}</span> @endif
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="emp-sheet-card" id="emp-paternidad-section" data-sexo-section="hombre" style="{{ $sexo === 'hombre' ? '' : 'display: none;' }}">
        <div class="emp-section-title">Permiso de paternidad</div>
        <div class="emp-section-body">
            <table class="emp-table emp-ficha">
                <tbody>
                    <tr>
                        <th>Fecha de permiso</th>
                        <td>
                            <div class="emp-date-wrap" style="max-width: 18rem;">
                                <input type="date" class="emp-input emp-date-input" wire:model="data.fecha_permiso_paternidad" value="{{ $dateValue($get('fecha_permiso_paternidad')) }}" />
                                <button type="button" class="emp-picker-btn" onclick="abrirSelector(this)" aria-label="Seleccionar fecha de permiso de paternidad">{!! $calendarIcon !!}</button>
                            </div>
                            <p class="emp-legend" style="margin: .45rem 0 0;">(5 días, por nacimiento o adopción)</p>
                            @if ($errorPara('fecha_permiso_paternidad')) <span class="emp-error">{{ $errorPara('fecha_permiso_paternidad') }}</span> @endif
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    window.normalizarTiempo = function (input) {
        let value = String(input.value || '').trim();
        const match = value.match(/^(\d{1,2}):?(\d{2})$/);

        if (match) {
            const hours = Math.max(0, Math.min(23, parseInt(match[1], 10)));
            const minutes = Math.max(0, Math.min(59, parseInt(match[2], 10)));
            value = String(hours).padStart(2, '0') + ':' + String(minutes).padStart(2, '0');
        }

        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        window.recalcularHorario();
    };

    window.abrirSelector = function (button) {
        const wrapper = button.parentElement;

        if (!wrapper) {
            return;
        }

        const nativeTime = wrapper.querySelector('.emp-time-native');
        const visibleTime = wrapper.querySelector('.emp-time-text');
        let input = wrapper.querySelector('input[type="date"]') || wrapper.querySelector('input');

        if (nativeTime && visibleTime) {
            input = nativeTime;

            if (/^\d{2}:\d{2}$/.test(visibleTime.value)) {
                nativeTime.value = visibleTime.value;
            }
        }

        if (!input) {
            return;
        }

        if (typeof input.showPicker === 'function') {
            try {
                input.showPicker();
                return;
            } catch (error) {
                // Fallback: focus the input so the native picker can be used.
            }
        }

        input.focus();
        input.click();
    };

    window.aplicarReloj = function (picker) {
        const wrapper = picker.closest('.emp-time-wrap');
        const visible = wrapper ? wrapper.querySelector('.emp-time-text') : null;

        if (!visible || !picker.value) {
            return;
        }

        visible.value = picker.value;
        visible.dispatchEvent(new Event('input', { bubbles: true }));
        visible.dispatchEvent(new Event('change', { bubbles: true }));
        window.recalcularHorario();
    };

    window.toggleSexoSections = function () {
        const selected = document.querySelector('input[name="emp-sexo"]:checked');
        const value = selected ? selected.value : null;

        document.querySelectorAll('[data-sexo-section]').forEach((section) => {
            section.style.display = section.dataset.sexoSection === value ? '' : 'none';
        });
    };

    window.recalcularHorario = function () {
        const table = document.getElementById('horario-pactado-table');

        if (!table) {
            return;
        }

        const toMinutes = (value) => {
            const parts = String(value || '').split(':');

            if (parts.length !== 2) {
                return null;
            }

            const hours = parseInt(parts[0], 10);
            const minutes = parseInt(parts[1], 10);

            if (!Number.isFinite(hours) || !Number.isFinite(minutes) || hours < 0 || hours > 23 || minutes < 0 || minutes > 59) {
                return null;
            }

            return (hours * 60) + minutes;
        };

        const format = (total) => {
            const safe = Math.max(0, total);
            const hours = Math.floor(safe / 60);
            const minutes = safe % 60;

            return String(hours).padStart(2, '0') + ':' + String(minutes).padStart(2, '0');
        };

        let total = 0;

        table.querySelectorAll('tbody tr[data-day]').forEach((row) => {
            const labora = row.querySelector('[data-role="labora"]')?.checked ?? false;
            const entrada = toMinutes(row.querySelector('[data-time-field="entrada"]')?.value);
            const salidaRaw = toMinutes(row.querySelector('[data-time-field="salida"]')?.value);
            const puedeSalir = row.querySelector('[data-role="puede_salir"]')?.checked ?? false;
            const reposo = Math.max(0, parseInt(row.querySelector('[data-role="reposo"]')?.value || '0', 10) || 0);
            let effective = 0;

            if (labora && entrada !== null && salidaRaw !== null) {
                const salida = salidaRaw <= entrada ? salidaRaw + 1440 : salidaRaw;
                const base = Math.max(0, salida - entrada);
                effective = puedeSalir ? Math.max(0, base - reposo) : base + reposo;
            }

            total += effective;

            const cell = row.querySelector('[data-efectivas]');

            if (cell) {
                cell.textContent = format(effective);
            }
        });

        const totalCell = table.querySelector('[data-total-jornada]');

        if (totalCell) {
            totalCell.textContent = format(total) + ' hrs';
        }
    };

    window.toggleSexoSections();
    window.recalcularHorario();
</script>
