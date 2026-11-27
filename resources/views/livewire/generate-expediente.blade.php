<div class="socap-dashboard">
    {{-- Encabezado institucional --}}
    <section class="socap-hero">
        <div>
            <p class="socap-kicker">Control · Trazabilidad · Evidencia · Auditoría</p>
            <h1>Expediente de Colaborador</h1>
            <p>Genera el expediente de jornada laboral por colaborador y periodo para su exhibición ante las instancias autorizadas.</p>
        </div>
        <div class="socap-hero-meta">
            <span>{{ ucfirst(auth()->user()?->getRoleNames()->first() ?? 'Panel administrativo') }}</span>
            <strong>{{ now()->translatedFormat('l, d \d\e F \d\e Y') }}</strong>
        </div>
    </section>

    {{-- Parámetros del expediente --}}
    <section class="socap-panel socap-panel-form">
        <div class="socap-panel-heading">
            <div>
                <h2>Parámetros del expediente</h2>
                <p>Selecciona el colaborador y el rango de fechas a consultar</p>
            </div>
            <span class="socap-panel-mark">01</span>
        </div>

        <div class="socap-form">
            <div class="socap-field socap-field-employee">
                <label for="expediente-employee">Colaborador</label>
                <input id="expediente-employee" type="text" autocomplete="off"
                       placeholder="Escribe al menos {{ $minSearchLength }} caracteres..."
                       wire:model.live.debounce.350ms="employeeSearch" />

                @if($employee_id)
                    <span class="socap-field-selected">Seleccionado: {{ $employeeSearch }}</span>
                @endif

                @unless($employee_id)
                    @if($employeeResults->isNotEmpty())
                        <ul class="socap-search-results">
                            @foreach($employeeResults as $emp)
                                <li wire:key="employee-result-{{ $emp->id }}">
                                    <button type="button" wire:click="selectEmployee({{ $emp->id }})">
                                        <strong>{{ $emp->numero_empleado }}</strong>
                                        <span>{{ $emp->nombre_completo }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif(mb_strlen(trim($employeeSearch)) >= $minSearchLength)
                        <span class="socap-field-hint">Sin coincidencias.</span>
                    @elseif(mb_strlen(trim($employeeSearch)) > 0)
                        <span class="socap-field-hint">Escribe al menos {{ $minSearchLength }} caracteres para ver resultados.</span>
                    @endif
                @endunless

                @error('employee_id') <span class="socap-field-error">{{ $message }}</span> @enderror
            </div>

            <div class="socap-field">
                <label for="expediente-start">Desde</label>
                <input id="expediente-start" type="date" wire:model="start_date" />
                @error('start_date') <span class="socap-field-error">{{ $message }}</span> @enderror
            </div>

            <div class="socap-field">
                <label for="expediente-end">Hasta</label>
                <input id="expediente-end" type="date" wire:model="end_date" />
                @error('end_date') <span class="socap-field-error">{{ $message }}</span> @enderror
            </div>

            <div class="socap-form-actions">
                <button type="button" wire:click="generate" wire:loading.attr="disabled" class="socap-btn">
                    <span wire:loading.remove wire:target="generate">Generar expediente</span>
                    <span wire:loading wire:target="generate">Generando...</span>
                </button>
            </div>
        </div>
    </section>

    {{-- Reporte --}}
    @if($report)
        <section class="socap-report" id="expediente-report">
            <article class="socap-panel">
                <div class="socap-panel-heading">
                    <div>
                        <h2>Expediente de Jornada Laboral</h2>
                        <p>{{ $report['employee']->nombre_completo }}</p>
                    </div>
                    <span class="socap-pill is-ok">Información íntegra</span>
                </div>

                <div class="socap-doc-meta">
                    <span>ID<b>{{ $report['employee']->numero_empleado }}</b></span>
                    <span>Puesto<b>{{ $report['employee']->puesto ?? '—' }}</b></span>
                    <span>Centro de trabajo<b>{{ $report['employee']->workCenter?->nombre ?? '—' }}</b></span>
                    <span>Periodo<b>{{ $report['period'] }}</b></span>
                </div>
            </article>

            <div class="socap-kpis socap-kpis-report">
                <div class="socap-kpi"><span>Jornada ordinaria</span><strong>{{ $report['summary']['ordinary'] }}</strong><small>Horas esperadas del periodo</small></div>
                <div class="socap-kpi"><span>Jornada efectiva</span><strong class="is-ok">{{ $report['summary']['effective'] }}</strong><small>Horas registradas</small></div>
                <div class="socap-kpi"><span>Extraordinario</span><strong class="is-warn">{{ $report['summary']['overtime'] }}</strong><small>Tiempo adicional al horario</small></div>
                <div class="socap-kpi"><span>Correcciones</span><strong>{{ $report['corrections_count'] }}</strong><small>Eventos con trazabilidad</small></div>
            </div>

            <article class="socap-panel socap-table-panel">
                <div class="socap-panel-heading">
                    <div>
                        <h2>Registros de jornada</h2>
                        <p>Eventos originales y sus correcciones autorizadas</p>
                    </div>
                    <span class="socap-panel-mark">02</span>
                </div>
                <div class="socap-table-wrap">
                    <table>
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
                            @forelse($report['events'] as $event)
                                <tr class="{{ $event['is_original'] ? 'is-original' : 'is-corrected' }}">
                                    <td>{{ $event['date'] }} {{ $event['time'] }}</td>
                                    <td><span class="socap-pill {{ $event['event'] === 'Entrada' ? 'is-ok' : 'is-warn' }}">{{ $event['event'] }}</span></td>
                                    <td>
                                        @if ($event['clasificacion_color'])
                                            <span class="socap-pill {{ $event['clasificacion_color'] }}">{{ $event['clasificacion'] }}</span>
                                        @else
                                            {{ $event['clasificacion'] }}
                                        @endif
                                    </td>
                                    <td>
                                        @if ($event['has_incidencia'])
                                            <span class="socap-pill is-warn">{{ $event['incidencia'] }}</span>
                                        @else
                                            Sin incidencia
                                        @endif
                                    </td>
                                    <td>{{ $event['origin'] }}</td>
                                    <td><span class="socap-pill {{ $event['is_original'] ? 'is-info' : 'is-warn' }}">{{ $event['status'] }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="socap-table-empty">No se encontraron registros de jornada para este periodo.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>

            <div class="socap-correction-note">
                <strong>Declaración de trazabilidad.</strong> La consulta presenta el registro original y, cuando existen, sus eventos posteriores de corrección y autorización. Esta vista es de solo lectura y está diseñada para facilitar la exhibición de información ante las instancias autorizadas.
            </div>

            <article class="socap-panel">
                <div class="socap-panel-heading">
                    <div>
                        <h2>Histórico de solicitudes de corrección</h2>
                        <p>Solicitudes registradas en el periodo y su efecto sobre el registro original</p>
                    </div>
                    <span class="socap-panel-mark">03</span>
                </div>

                @if(empty($report['corrections']))
                    <p class="chg-empty">Sin solicitudes de corrección registradas en el periodo.</p>
                @else
                    <div class="chg-list" role="list">
                        @foreach($report['corrections'] as $correction)
                            <article class="chg-item" role="listitem">
                                <div class="chg-item-head">
                                    <strong>Solicitada el {{ $correction['requested_at'] }}</strong>
                                    <span>{{ $correction['resolved_label'] }} · Autorizó: {{ $correction['actor'] }}</span>
                                </div>
                                <div class="chg-diff">
                                    <div>
                                        <span>Tipo</span>
                                        <b>{{ ucfirst($correction['tipo_anterior']) }} <span class="chg-arrow">&rarr;</span> {{ ucfirst($correction['tipo_nuevo']) }}</b>
                                    </div>
                                    <div>
                                        <span>Fecha y hora</span>
                                        <b>{{ $correction['fecha_hora_anterior'] }} <span class="chg-arrow">&rarr;</span> {{ $correction['fecha_hora_nueva'] }}</b>
                                    </div>
                                </div>
                                @if(filled($correction['motivo']))
                                    <p class="chg-motivo">Motivo: {{ $correction['motivo'] }}</p>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endif
            </article>

            <article class="socap-panel socap-table-panel">
                <div class="socap-panel-heading">
                    <div>
                        <h2>Incidencias</h2>
                        <p>Incidencias ligadas a los registros de jornada mostrados arriba</p>
                    </div>
                    <span class="socap-panel-mark">04</span>
                </div>
                <div class="socap-table-wrap">
                    <table>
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
                            @forelse($report['incidents'] as $incident)
                                <tr>
                                    <td>{{ $incident['id'] }}</td>
                                    <td>
                                        {{ $incident['check_in_id'] }}
                                        @if ($incident['check_in_at'] !== '—')
                                            <br><span class="chg-item-head">{{ $incident['check_in_at'] }} · {{ $incident['check_in_tipo'] }}</span>
                                        @endif
                                    </td>
                                    <td><span class="socap-pill is-info">{{ $incident['tipo_label'] }}</span></td>
                                    <td>
                                        <span class="socap-pill {{ $incident['estado'] === 'aprobado' ? 'is-ok' : ($incident['estado'] === 'pendiente' ? 'is-warn' : 'is-danger') }}">{{ $incident['estado_label'] }}</span>
                                    </td>
                                    <td>{{ $incident['motivo'] }}</td>
                                    <td>{{ $incident['requested_at'] }}</td>
                                    <td>{{ $incident['resolved_at'] }}</td>
                                    <td>{{ $incident['actor'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="socap-table-empty">No hay incidencias ligadas a los registros de jornada de este periodo.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="socap-panel socap-table-panel">
                <div class="socap-panel-heading">
                    <div>
                        <h2>Vacaciones y ausencias</h2>
                        <p>Registros del colaborador en el periodo y saldo de vacaciones del ejercicio {{ $report['vacation_summary']['year'] }}</p>
                    </div>
                    <span class="socap-panel-mark">05</span>
                </div>

                <div class="socap-doc-meta">
                    <span>Vacaciones por antigüedad<b>{{ $report['vacation_summary']['entitled'] }} días</b></span>
                    <span>Disfrutadas en el ejercicio<b>{{ $report['vacation_summary']['used'] }} días</b></span>
                    <span>Pendientes de disfrutar<b>{{ $report['vacation_summary']['pending'] }} días</b></span>
                </div>

                <div class="socap-table-wrap">
                    <table>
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
                            @forelse($report['leave_requests'] as $leave)
                                <tr>
                                    <td>{{ $leave['tipo_label'] }}</td>
                                    <td>{{ $leave['fecha_inicio'] }}</td>
                                    <td>{{ $leave['fecha_fin'] }}</td>
                                    <td>{{ $leave['dias'] }}</td>
                                    <td>
                                        <span class="socap-pill {{ $leave['estatus'] === 'autorizado' ? 'is-ok' : ($leave['estatus'] === 'pendiente' ? 'is-warn' : 'is-danger') }}">{{ $leave['estatus_label'] }}</span>
                                    </td>
                                    <td>{{ filled($leave['nota']) ? $leave['nota'] : '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="socap-table-empty">Sin vacaciones ni ausencias registradas en el periodo.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>

            <footer class="socap-footnote">
                <strong>Folio de exhibición:</strong> EXP-{{ now()->format('Y') }}-{{ str_pad($report['employee']->id, 5, '0', STR_PAD_LEFT) }}
                · <strong>Generado:</strong> {{ $report['generated_at'] }}
                · <strong>Usuario:</strong> {{ $report['generated_by'] }}
            </footer>

            <div class="socap-report-actions">
                <a href="{{ $report['pdf_url'] }}" target="_blank" rel="noopener" class="socap-btn is-secondary">Generar PDF</a>
            </div>
        </section>
    @endif
</div>
