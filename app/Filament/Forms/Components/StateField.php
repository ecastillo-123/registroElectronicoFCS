<?php

namespace App\Filament\Forms\Components;

use Filament\Forms\Components\Hidden;

class StateField extends Hidden
{
    public function toEmbeddedHtml(): string
    {
        return '<span class="fi-fo-state-field" hidden></span>';
    }
}
