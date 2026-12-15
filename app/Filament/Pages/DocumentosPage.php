<?php

namespace App\Filament\Pages;

use App\Models\Document;
use Filament\Pages\Page;

class DocumentosPage extends Page
{
    protected static ?string $navigationLabel = 'Documentos';

    protected static ?string $title = 'Documentos';

    protected static ?string $slug = 'documentos';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.documentos';

    public static function getNavigationGroup(): ?string
    {
        return 'Documentos';
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-document-text';
    }

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'documentos' => Document::query()
                ->where('activo', true)
                ->orderBy('id')
                ->get(),
        ];
    }
}
