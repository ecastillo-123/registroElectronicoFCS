<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

abstract class DocumentoPdfPage extends Page
{
    /**
     * Clave del documento dentro de DocumentoPdfController::DOCUMENTOS.
     */
    protected static string $documento = '';

    protected string $view = 'filament.pages.documento-pdf';

    public static function getNavigationGroup(): ?string
    {
        return 'Documentos';
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-document-text';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'titulo' => static::$title,
            'pdfUrl' => route('admin.documentos.ver', ['documento' => static::$documento]),
            'pdfDownloadUrl' => route('admin.documentos.descargar', ['documento' => static::$documento]),
        ];
    }
}
