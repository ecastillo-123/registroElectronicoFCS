<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentoPdfController extends Controller
{
    /**
     * Lista blanca de documentos disponibles en el panel.
     *
     * @var array<string, array{archivo: string, nombre: string}>
     */
    private const DOCUMENTOS = [
        'aviso-privacidad' => ['archivo' => 'avisoprivacidad.pdf', 'nombre' => 'aviso-de-privacidad.pdf'],
        'manual-institucional' => ['archivo' => 'ManualInstitucional.pdf', 'nombre' => 'manual-institucional.pdf'],
        'convenio-acuse-individual' => ['archivo' => 'ConvenioAcuseIndividual.pdf', 'nombre' => 'convenio-acuse-individual.pdf'],
    ];

    public function descargar(string $documento): BinaryFileResponse
    {
        $doc = $this->documento($documento);

        return response()->download($doc['ruta'], $doc['nombre'], [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function ver(string $documento): BinaryFileResponse
    {
        $doc = $this->documento($documento);

        return response()->file($doc['ruta'], [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$doc['nombre'].'"',
        ]);
    }

    /**
     * @return array{ruta: string, nombre: string}
     */
    private function documento(string $documento): array
    {
        abort_unless(isset(self::DOCUMENTOS[$documento]), 404, 'Documento no encontrado.');

        $config = self::DOCUMENTOS[$documento];
        $ruta = base_path($config['archivo']);

        abort_unless(is_file($ruta), 404, 'No se encontró el documento.');

        return ['ruta' => $ruta, 'nombre' => $config['nombre']];
    }
}
