@php
    $record = $record ?? ($getRecord() ?? null);
    $effects = ($record?->effects ?? collect())->sortBy('created_at')->values();
@endphp

@if ($effects->isEmpty())
    <p class="chg-empty">Sin cambios registrados.</p>
@else
    <div class="chg-list" role="list">
        @foreach ($effects as $effect)
            <article class="chg-item" role="listitem">
                <div class="chg-item-head">
                    <strong>Aprobado el {{ $effect->correctionRequest?->aprobado_at?->format('d/m/Y H:i') ?? $effect->created_at?->format('d/m/Y H:i') ?? '—' }}</strong>
                    <span>Autorizó: {{ app(\App\Services\EmployeeResolver::class)->userById($effect->correctionRequest?->aprobado_por)?->name ?? '—' }}</span>
                </div>
                <div class="chg-diff">
                    <div>
                        <span>Tipo</span>
                        <b>{{ ucfirst($effect->tipo_anterior ?? '—') }} <span class="chg-arrow">&rarr;</span> {{ ucfirst($effect->tipo) }}</b>
                    </div>
                    <div>
                        <span>Fecha y hora</span>
                        <b>{{ $effect->fecha_hora_anterior?->format('d/m/Y H:i') ?? '—' }} <span class="chg-arrow">&rarr;</span> {{ $effect->fecha_hora?->format('d/m/Y H:i') ?? '—' }}</b>
                    </div>
                </div>
                @if (filled($effect->correctionRequest?->motivo))
                    <p class="chg-motivo">Motivo: {{ $effect->correctionRequest->motivo }}</p>
                @endif
            </article>
        @endforeach
    </div>
@endif
