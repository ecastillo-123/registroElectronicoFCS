<x-filament-panels::page>
    <div class="socap-dashboard">
        <section class="socap-hero">
            <div>
                <p class="socap-kicker">Control · Trazabilidad · Evidencia · Auditoría</p>
                <h1>Reportes de evidencias</h1>
                <p>Genera reportes institucionales de los registros de jornada y sus eventos de evidencia en formato Excel, PDF o impresión directa.</p>
            </div>
            <div class="socap-hero-meta">
                <span>{{ ucfirst(auth()->user()?->getRoleNames()->first() ?? 'Panel administrativo') }}</span>
                <strong>{{ now()->translatedFormat('l, d \d\e F \d\e Y') }}</strong>
            </div>
        </section>

        <section class="socap-panel socap-panel-form">
            <div class="socap-panel-heading">
                <div>
                    <h2>Parámetros del reporte</h2>
                    <p>Selecciona el reporte, el colaborador y el rango de fechas</p>
                </div>
                <span class="socap-panel-mark">01</span>
            </div>

            <form method="GET" action="{{ route('admin.reportes.generar') }}" id="reportes-form">
                <div style="display:grid;gap:1rem;grid-template-columns:minmax(0,2fr) minmax(0,1.4fr) minmax(0,1fr);align-items:end;">
                    <div class="socap-field">
                        <label for="reporte-tipo">Reporte</label>
                        <select id="reporte-tipo" name="tipo" required>
                            @foreach ($tipos as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="socap-field">
                        <label for="reporte-empleado">Colaborador</label>
                        <select id="reporte-empleado" name="employee_id">
                            <option value="">Todos los colaboradores</option>
                            @foreach ($empleados as $empleado)
                                <option value="{{ $empleado['id'] }}">{{ $empleado['label'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="socap-field">
                        <label for="reporte-modo">Filtro de fechas</label>
                        <select id="reporte-modo" name="modo">
                            <option value="periodo">Por periodo</option>
                            <option value="fecha">Por fecha</option>
                        </select>
                    </div>
                </div>

                <p class="socap-field-hint" id="reporte-empleado-hint" style="margin:0.4rem 0 0;">Opcional: filtra el reporte a un colaborador.</p>

                <div style="display:grid;gap:1rem;grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(0,1fr) auto;align-items:end;margin-top:0.85rem;">
                    <div class="socap-field" data-filtro="periodo">
                        <label for="reporte-desde">Desde</label>
                        <input id="reporte-desde" type="date" name="desde" value="{{ now()->startOfMonth()->toDateString() }}" />
                    </div>

                    <div class="socap-field" data-filtro="periodo">
                        <label for="reporte-hasta">Hasta</label>
                        <input id="reporte-hasta" type="date" name="hasta" value="{{ now()->toDateString() }}" />
                    </div>

                    <div class="socap-field" data-filtro="fecha" hidden>
                        <label for="reporte-fecha">Fecha</label>
                        <input id="reporte-fecha" type="date" name="fecha" value="{{ now()->toDateString() }}" />
                    </div>

                    <div class="socap-form-actions" style="flex-wrap:wrap;">
                        <button type="submit" name="formato" value="excel" class="socap-btn">Excel</button>
                        <button type="submit" name="formato" value="pdf" class="socap-btn is-secondary">PDF</button>
                        <button type="submit" name="formato" value="imprimir" class="socap-btn is-secondary">Imprimir</button>
                    </div>
                </div>
            </form>
        </section>

        <footer class="socap-footnote">
            <b>Arquitectura de evidencia:</b> el registro original se conserva; cada reporte expone sus eventos de corrección, autorización, incidencia y ausencia con trazabilidad de usuario y fecha.
        </footer>
    </div>

    <script>
        (function () {
            const form = document.getElementById('reportes-form');

            if (!form) {
                return;
            }

            const tipo = document.getElementById('reporte-tipo');
            const empleado = document.getElementById('reporte-empleado');
            const hint = document.getElementById('reporte-empleado-hint');
            const modo = document.getElementById('reporte-modo');

            function syncTipo() {
                const requerido = tipo.value === 'trazabilidad';
                empleado.required = requerido;
                hint.textContent = requerido
                    ? 'Requerido para la trazabilidad por trabajador.'
                    : 'Opcional: filtra el reporte a un colaborador.';
            }

            function syncModo() {
                const esFecha = modo.value === 'fecha';

                form.querySelectorAll('[data-filtro="periodo"]').forEach((el) => { el.hidden = esFecha; });
                form.querySelectorAll('[data-filtro="fecha"]').forEach((el) => { el.hidden = !esFecha; });
            }

            tipo.addEventListener('change', syncTipo);
            modo.addEventListener('change', syncModo);

            syncTipo();
            syncModo();
        })();
    </script>
</x-filament-panels::page>
