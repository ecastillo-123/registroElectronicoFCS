<?php

namespace App\Services;

use App\Models\CalendarDay;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

class CalendarDayExporter
{
    /**
     * @param  Collection<int, CalendarDay>  $records
     */
    public static function excel(Collection $records): Response
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dias_inhabiles_').'.xlsx';

        $writer = new Writer(new Options);
        $writer->openToFile($tmp);

        $writer->addRow(Row::fromValues([
            'Fecha',
            'Tipo',
            'Etiqueta',
        ]));

        foreach ($records as $day) {
            $writer->addRow(Row::fromValues([
                $day->fecha?->format('d/m/Y') ?? '',
                $day->tipo_label,
                $day->etiqueta ?? '',
            ]));
        }

        $writer->close();

        return response()->download($tmp, 'dias_inhabiles_'.now()->format('Ymd_His').'.xlsx')->deleteFileAfterSend();
    }

    /**
     * @param  Collection<int, CalendarDay>  $records
     */
    public static function pdf(Collection $records): Response
    {
        $pdf = Pdf::loadView('filament.exports.dias-inhabiles-pdf', [
            'records' => $records,
            'generado_en' => now(),
        ])
            ->setPaper('letter', 'portrait')
            ->output();

        $filename = 'dias_inhabiles_'.now()->format('Ymd_His').'.pdf';

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf;
        }, $filename, ['Content-Type' => 'application/pdf']);
    }
}
