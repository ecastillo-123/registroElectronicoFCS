<x-filament-panels::page>
    <style>
        .documentos-grid {
            display: grid;
            gap: 1rem;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        }

        .documento-card {
            background: #ffffff;
            border: 1px solid #dce7fb;
            border-radius: 0.75rem;
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
            padding: 1.15rem;
        }

        html.dark .documento-card {
            background: #111827;
            border-color: rgba(59, 130, 246, 0.28);
        }

        .documento-card h3 {
            font-size: 1rem;
            font-weight: 700;
            margin: 0;
        }

        .documento-card p {
            font-size: 0.85rem;
            line-height: 1.45;
            margin: 0;
        }

        .documento-card-meta {
            font-size: 0.75rem;
            opacity: 0.75;
        }

        .documento-card-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: auto;
        }

        .documentos-empty {
            border: 1px dashed #dce7fb;
            border-radius: 0.75rem;
            padding: 2rem;
            text-align: center;
        }
    </style>

    @if ($documentos->isEmpty())
        <div class="documentos-empty">
            <p>No hay documentos disponibles por el momento.</p>
        </div>
    @else
        <div class="documentos-grid">
            @foreach ($documentos as $documento)
                <article class="documento-card">
                    <div>
                        <h3>{{ $documento->titulo }}</h3>
                        @if ($documento->descripcion)
                            <p>{{ $documento->descripcion }}</p>
                        @endif
                    </div>

                    <span class="documento-card-meta">
                        Actualizado: {{ $documento->updated_at?->format('d/m/Y H:i') ?? '—' }}
                    </span>

                    <div class="documento-card-actions">
                        <a
                            href="{{ route('admin.documentos.ver', ['documento' => $documento->clave]) }}"
                            class="socap-btn"
                            target="_blank"
                            rel="noopener"
                        >
                            Ver
                        </a>
                        <a
                            href="{{ route('admin.documentos.descargar', ['documento' => $documento->clave]) }}"
                            class="socap-btn is-secondary"
                            target="_blank"
                            rel="noopener"
                        >
                            Descargar
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
