<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Document extends Model
{
    protected $connection = 'central';

    protected $fillable = [
        'clave',
        'titulo',
        'descripcion',
        'archivo_path',
        'nombre_original',
        'activo',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /**
     * Archivos PDF legados incluidos en la raíz del repositorio.
     *
     * @var array<string, string>
     */
    protected const LEGACY_FILES = [
        'manual-institucional' => 'ManualInstitucional.pdf',
        'convenio-acuse-individual' => 'ConvenioAcuseIndividual.pdf',
        'aviso-privacidad' => 'avisoprivacidad.pdf',
    ];

    public function archivoAbsoluto(): ?string
    {
        if (filled($this->archivo_path) && Storage::disk('local')->exists($this->archivo_path)) {
            return Storage::disk('local')->path($this->archivo_path);
        }

        $legacyFile = self::LEGACY_FILES[$this->clave] ?? null;

        if ($legacyFile !== null) {
            $legacyPath = base_path($legacyFile);

            if (is_file($legacyPath)) {
                return $legacyPath;
            }
        }

        return null;
    }

    public function nombreDescarga(): string
    {
        return $this->nombre_original ?: $this->clave.'.pdf';
    }

    protected static function booted(): void
    {
        static::updated(function (Document $document): void {
            if (! $document->wasChanged('archivo_path')) {
                return;
            }

            $previousPath = $document->getOriginal('archivo_path');

            if (filled($previousPath)) {
                Storage::disk('local')->delete($previousPath);
            }
        });

        static::deleted(function (Document $document): void {
            if (filled($document->archivo_path)) {
                Storage::disk('local')->delete($document->archivo_path);
            }
        });
    }
}
