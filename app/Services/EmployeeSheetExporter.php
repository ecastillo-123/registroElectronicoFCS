<?php

namespace App\Services;

use App\Filament\Resources\Employees\Schemas\EmployeeForm;
use App\Models\WorkCenter;
use App\Tenancy\TenantManager;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

class EmployeeSheetExporter
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        $data = EmployeeForm::normalizeData($data);
        $schedule = $data['horario_pactado'] ?? EmployeeSchedule::default();
        $sexo = $data['sexo'] ?? null;
        $workCenter = filled($data['work_center_id'] ?? null)
            ? WorkCenter::query()->find($data['work_center_id'])
            : null;

        $ficha = [
            ['label' => 'Número de Colaborador', 'value' => (string) ($data['numero_empleado'] ?? '')],
            ['label' => 'Nombre', 'value' => (string) ($data['nombre'] ?? '')],
            ['label' => 'Primer Apellido', 'value' => (string) ($data['apellido_paterno'] ?? '')],
            ['label' => 'Segundo Apellido', 'value' => (string) ($data['apellido_materno'] ?? '')],
            ['label' => 'RFC', 'value' => (string) ($data['rfc'] ?? '')],
            ['label' => 'CURP', 'value' => (string) ($data['curp'] ?? '')],
            ['label' => 'Sexo', 'value' => EmployeeForm::SEX_OPTIONS[$sexo] ?? ''],
            ['label' => 'Número de Celular', 'value' => (string) ($data['telefono'] ?? '')],
            ['label' => 'Correo electrónico', 'value' => (string) ($data['email'] ?? '')],
            ['label' => 'Sucursal', 'value' => (string) ($workCenter?->nombre ?? '')],
            ['label' => 'Área', 'value' => (string) ($data['area'] ?? '')],
            ['label' => 'Departamento', 'value' => (string) ($data['departamento'] ?? '')],
            ['label' => 'Puesto', 'value' => (string) ($data['puesto'] ?? '')],
            ['label' => 'Fecha de Ingreso', 'value' => self::date($data['fecha_ingreso'] ?? null)],
            ['label' => 'Salario diario', 'value' => self::money($data['salario_diario'] ?? null)],
            ['label' => 'Zona salarial', 'value' => EmployeeForm::ZONA_SALARIAL_OPTIONS[$data['zona_salarial'] ?? ''] ?? ''],
            ['label' => 'Edad / Condición', 'value' => EmployeeForm::EDAD_CONDICION_OPTIONS[$data['edad_condicion'] ?? ''] ?? ''],
            ['label' => 'Jornada', 'value' => EmployeeSchedule::JORNADAS[$data['jornada_pactada'] ?? ''] ?? ''],
        ];

        $horario = [];

        foreach (EmployeeSchedule::DAYS as $dayKey => $dayLabel) {
            $day = $schedule[$dayKey] ?? EmployeeSchedule::emptyDay();

            $horario[] = [
                'dia' => $dayLabel,
                'labora' => ($day['labora'] ?? false) ? 'Sí' : 'No',
                'modalidad' => EmployeeSchedule::MODALIDADES[$day['modalidad'] ?? ''] ?? '—',
                'entrada' => $day['entrada'] ?: '—',
                'salida' => $day['salida'] ?: '—',
                'interrupcion_inicio' => $day['interrupcion_inicio'] ?: '—',
                'interrupcion_fin' => $day['interrupcion_fin'] ?: '—',
                'puede_salir' => ($day['puede_salir'] ?? false) ? 'Sí' : 'No',
                'reposo_minutos' => (string) ((int) ($day['reposo_minutos'] ?? 0)),
                'efectivas' => EmployeeSchedule::formatMinutes((int) ($day['efectivas_minutos'] ?? 0)),
            ];
        }

        $maternidad = [];

        if ($sexo === 'mujer') {
            $maternidad = [
                ['label' => 'Estado de gestación', 'value' => EmployeeForm::ESTADO_GESTACION_OPTIONS[$data['estado_gestacion'] ?? ''] ?? ''],
                ['label' => 'Fecha probable de parto', 'value' => self::date($data['fecha_probable_parto'] ?? null)],
                ['label' => 'Fecha real de parto', 'value' => self::date($data['fecha_real_parto'] ?? null)],
                ['label' => 'Semanas prenatales transferidas (0-4)', 'value' => isset($data['semanas_prenatales_transferidas']) && $data['semanas_prenatales_transferidas'] !== null ? (string) $data['semanas_prenatales_transferidas'] : ''],
                ['label' => 'Tipo de licencia', 'value' => EmployeeForm::TIPO_LICENCIA_OPTIONS[$data['tipo_licencia'] ?? ''] ?? ''],
                ['label' => 'Lactancia: (6 meses)', 'value' => self::date($data['fecha_lactancia'] ?? null)],
                ['label' => 'Adopción (6 semanas)', 'value' => self::date($data['fecha_adopcion'] ?? null)],
                ['label' => 'Peligro para la salud (art. 166 LFT)', 'value' => ($data['peligro_salud'] ?? false) ? 'Sí' : 'No'],
            ];
        }

        $paternidad = $sexo === 'hombre'
            ? [['label' => 'Fecha de permiso de paternidad', 'value' => self::date($data['fecha_permiso_paternidad'] ?? null)]]
            : [];

        return [
            'title' => 'Ficha del colaborador',
            'company' => app(TenantManager::class)->connectedCompany()?->nombre,
            'generated_at' => now(),
            'ficha' => $ficha,
            'horario' => $horario,
            'total_semanal' => EmployeeSchedule::formatMinutes(EmployeeSchedule::totalMinutes($schedule)).' hrs',
            'maternidad' => $maternidad,
            'paternidad' => $paternidad,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function pdf(array $data): Response
    {
        $sheet = self::prepare($data);

        $pdf = Pdf::loadView('filament.exports.employee-sheet-pdf', [
            'sheet' => $sheet,
        ])
            ->setPaper('letter', 'landscape')
            ->output();

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf;
        }, self::filename($sheet, 'pdf'), ['Content-Type' => 'application/pdf']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function excel(array $data): Response
    {
        $sheet = self::prepare($data);
        $tmp = tempnam(sys_get_temp_dir(), 'ficha_colaborador_').'.xlsx';

        $writer = new Writer(new Options);
        $writer->openToFile($tmp);

        $writer->addRow(Row::fromValues([$sheet['title']]));
        if (filled($sheet['company'])) {
            $writer->addRow(Row::fromValues(['Cooperativa', $sheet['company']]));
        }
        $writer->addRow(Row::fromValues(['Generado', now()->format('d/m/Y H:i')]));
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues(['FICHA DEL COLABORADOR']));
        foreach ($sheet['ficha'] as $item) {
            $writer->addRow(Row::fromValues([$item['label'], $item['value']]));
        }
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues(['HORARIO PACTADO']));
        $writer->addRow(Row::fromValues([
            'Día', 'Labora', 'Modalidad', 'Entrada', 'Salida', 'Interrup. Inicio', 'Interrup. Fin', '¿Puede Salir?', 'Reposo (min)', 'Efectivas',
        ]));
        foreach ($sheet['horario'] as $row) {
            $writer->addRow(Row::fromValues(array_values($row)));
        }
        $writer->addRow(Row::fromValues(['Jornada ordinaria semanal pactada (*Interrupción computada por no poder salir, art. 64 LFT)', '', '', '', '', '', '', '', '', $sheet['total_semanal']]));

        if ($sheet['maternidad'] !== []) {
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['MATERNIDAD, LACTANCIA Y PROTECCIÓN (Art.166 y 170 LFT)']));
            foreach ($sheet['maternidad'] as $item) {
                $writer->addRow(Row::fromValues([$item['label'], $item['value']]));
            }
        }

        if ($sheet['paternidad'] !== []) {
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['PERMISO DE PATERNIDAD']));
            foreach ($sheet['paternidad'] as $item) {
                $writer->addRow(Row::fromValues([$item['label'], $item['value']]));
            }
            $writer->addRow(Row::fromValues(['(5 días, por nacimiento o adopción)']));
        }

        $writer->close();

        return response()
            ->download($tmp, self::filename($sheet, 'xlsx'))
            ->deleteFileAfterSend();
    }

    private static function filename(array $sheet, string $extension): string
    {
        $base = Str::slug((string) ($sheet['ficha'][0]['value'] ?? 'ficha-colaborador'));

        if ($base === '') {
            $base = 'ficha-colaborador';
        }

        return 'ficha_colaborador_'.$base.'_'.now()->format('Ymd_His').'.'.$extension;
    }

    private static function date(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('d/m/Y');
        }

        $timestamp = strtotime((string) $value);

        return $timestamp !== false ? date('d/m/Y', $timestamp) : (string) $value;
    }

    private static function money(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        return '$'.number_format((float) $value, 2);
    }
}
