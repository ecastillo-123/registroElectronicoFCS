<x-filament-panels::page>
    <style>
        .documento-pdf-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
            margin-bottom: 1rem;
        }

        .documento-pdf-frame {
            background: #ffffff;
            border: 1px solid #dce7fb;
            border-radius: 0.75rem;
            height: 78vh;
            min-height: 480px;
            width: 100%;
        }

        html.dark .documento-pdf-frame {
            background: #111827;
            border-color: rgba(59, 130, 246, 0.28);
        }
    </style>

    <div class="documento-pdf-actions">
        <button type="button" class="socap-btn" onclick="imprimirDocumento()">
            Imprimir
        </button>

        <a href="{{ $pdfDownloadUrl }}" class="socap-btn is-secondary">
            Descargar PDF
        </a>
    </div>

    <iframe
        id="documento-pdf-frame"
        src="{{ $pdfUrl }}#view=FitH"
        class="documento-pdf-frame"
        title="{{ $titulo }}"
    ></iframe>

    <script>
        function imprimirDocumento() {
            const frame = document.getElementById('documento-pdf-frame');

            if (!frame) {
                return;
            }

            frame.focus();

            try {
                frame.contentWindow.print();
            } catch (error) {
                window.open('{{ $pdfUrl }}', '_blank');
            }
        }
    </script>
</x-filament-panels::page>
