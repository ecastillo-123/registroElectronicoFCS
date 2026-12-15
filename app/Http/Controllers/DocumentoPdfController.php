<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentoPdfController extends Controller
{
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
        $record = Document::query()
            ->where('clave', $documento)
            ->where('activo', true)
            ->first();

        abort_if($record === null, 404, 'Documento no encontrado.');

        $ruta = $record->archivoAbsoluto();

        abort_if($ruta === null || ! is_file($ruta), 404, 'No se encontró el documento.');

        return ['ruta' => $ruta, 'nombre' => $record->nombreDescarga()];
    }
}
