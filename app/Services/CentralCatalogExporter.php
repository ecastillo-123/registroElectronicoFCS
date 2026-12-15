<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

class CentralCatalogExporter
{
    /**
     * @param  array<int, string>  $headings
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function excel(string $title, array $headings, array $rows, ?string $company = null): Response
    {
        $tmp = tempnam(sys_get_temp_dir(), 'catalogo_').'.xlsx';

        $writer = new Writer(new Options);
        $writer->openToFile($tmp);

        $writer->addRow(Row::fromValues([$title]));

        if (filled($company)) {
            $writer->addRow(Row::fromValues(['Cooperativa', $company]));
        }

        $writer->addRow(Row::fromValues(['Generado', now()->format('d/m/Y H:i')]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(self::sheetRow($headings));

        foreach ($rows as $row) {
            $writer->addRow(self::sheetRow($row));
        }

        $writer->close();

        return response()
            ->download($tmp, self::filename($title, 'xlsx'))
            ->deleteFileAfterSend();
    }

    /**
     * @param  array<int, string>  $headings
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function pdf(string $title, array $headings, array $rows, ?string $company = null): Response
    {
        $pdf = Pdf::loadView('filament.exports.catalog-pdf', [
            'title' => $title,
            'headings' => $headings,
            'rows' => $rows,
            'company' => filled($company) ? $company : null,
            'generated_at' => now(),
            'total' => count($rows),
        ])
            ->setPaper('letter', 'landscape')
            ->output();

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf;
        }, self::filename($title, 'pdf'), ['Content-Type' => 'application/pdf']);
    }

    private static function filename(string $title, string $extension): string
    {
        $base = Str::slug($title);

        if ($base === '') {
            $base = 'reporte';
        }

        return $base.'_'.now()->format('Ymd_His').'.'.$extension;
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private static function sheetRow(array $values): Row
    {
        return Row::fromValues(array_map(static function (mixed $value): string|int|float|bool {
            if ($value === null) {
                return '';
            }

            if (is_scalar($value)) {
                return $value;
            }

            return $value instanceof \Stringable ? (string) $value : '';
        }, array_values($values)));
    }
}
