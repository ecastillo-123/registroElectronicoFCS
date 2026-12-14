<?php

namespace App\Filament\Pages;

class AvisoPrivacidadPage extends DocumentoPdfPage
{
    protected static ?string $navigationLabel = 'Aviso de privacidad';

    protected static ?string $title = 'Aviso de privacidad';

    protected static ?string $slug = 'aviso-de-privacidad';

    protected static ?int $navigationSort = 3;

    protected static string $documento = 'aviso-privacidad';
}
