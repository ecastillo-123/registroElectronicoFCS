<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a report array built by {@see ReportBuilder} into the supported
 * delivery formats. Keeping this generic means new report types only need a
 * builder, not an exporter.
 */
class ReportExporter
{
    /**
     * @param  array<string, mixed>  $report
     */
    public static function excel(array $report): Response
    {
        $tmp = tempnam(sys_get_temp_dir(), 'reporte_').'.xlsx';

        $writer = new Writer(new Options);
        $writer->openToFile($tmp);

        $writer->addRow(Row::fromValues([$report['titulo']]));
        $writer->addRow(Row::fromValues(['Periodo', $report['periodo']]));

        if (filled($report['colaborador'] ?? null)) {
            $writer->addRow(Row::fromValues(['Colaborador', $report['colaborador']]));
        }

        $writer->addRow(Row::fromValues(['Generado', now()->format('d/m/Y H:i')]));
        $writer->addRow(Row::fromValues([]));

        if (filled($report['resumen'] ?? [])) {
            foreach ($report['resumen'] as $item) {
                $writer->addRow(Row::fromValues([$item['label'], $item['value']]));
            }

            $writer->addRow(Row::fromValues([]));
        }

        $columns = $report['columnas'];

        $writer->addRow(Row::fromValues(array_map(
            fn (array $column): string => $column['label'],
            $columns,
        )));

        foreach ($report['filas'] as $fila) {
            $writer->addRow(Row::fromValues(array_map(
                fn (array $column): string => (string) ($fila[$column['key']] ?? ''),
                $columns,
            )));
        }

        $writer->close();

        return response()
            ->download($tmp, self::filename($report, 'xlsx'))
            ->deleteFileAfterSend();
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public static function pdf(array $report): Response
    {
        $pdf = Pdf::loadView('reports.reporte', [
            'report' => $report,
            'imprimir' => false,
        ])
            ->setPaper('letter', 'landscape')
            ->output();

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf;
        }, self::filename($report, 'pdf'), ['Content-Type' => 'application/pdf']);
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public static function filename(array $report, string $extension): string
    {
        $base = str($report['titulo'])->slug()->toString();

        return $base.'_'.now()->format('Ymd_His').'.'.$extension;
    }
}
