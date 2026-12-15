<?php

namespace App\Services;

class EmployeeSchedule
{
    public const DAYS = [
        'lunes' => 'Lunes',
        'martes' => 'Martes',
        'miercoles' => 'Miércoles',
        'jueves' => 'Jueves',
        'viernes' => 'Viernes',
        'sabado' => 'Sábado',
        'domingo' => 'Domingo',
    ];

    public const MODALIDADES = [
        'continua' => 'Continua',
        'discontinua' => 'Discontinua',
        'por_turnos' => 'Por turnos',
        'rotativa' => 'Rotativa',
    ];

    public const JORNADAS = [
        '2027_46' => '2027 — 46 hrs semanales',
        '2028_44' => '2028 — 44 hrs semanales',
        '2029_42' => '2029 — 42 hrs semanales',
        '2030_40' => '2030 — 40 hrs semanales',
    ];

    public static function default(): array
    {
        $schedule = [];

        foreach (array_keys(self::DAYS) as $day) {
            $schedule[$day] = self::emptyDay();
        }

        return $schedule;
    }

    public static function emptyDay(): array
    {
        return [
            'labora' => false,
            'modalidad' => null,
            'entrada' => null,
            'salida' => null,
            'interrupcion_inicio' => null,
            'interrupcion_fin' => null,
            'puede_salir' => false,
            'reposo_minutos' => 0,
            'efectivas_minutos' => 0,
        ];
    }

    public static function normalize(mixed $schedule): array
    {
        if (is_string($schedule)) {
            $decoded = json_decode($schedule, true);
            $schedule = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($schedule)) {
            $schedule = [];
        }

        $normalized = [];

        foreach (array_keys(self::DAYS) as $day) {
            $row = $schedule[$day] ?? null;

            if (! is_array($row)) {
                $row = collect($schedule)->first(
                    fn (mixed $item): bool => is_array($item) && ($item['dia'] ?? null) === $day
                ) ?? [];
            }

            $modalidad = is_string($row['modalidad'] ?? null) ? $row['modalidad'] : null;

            if (! array_key_exists((string) $modalidad, self::MODALIDADES)) {
                $modalidad = null;
            }

            $item = [
                'labora' => (bool) ($row['labora'] ?? false),
                'modalidad' => $modalidad,
                'entrada' => self::normalizeTime($row['entrada'] ?? null),
                'salida' => self::normalizeTime($row['salida'] ?? null),
                'interrupcion_inicio' => self::normalizeTime($row['interrupcion_inicio'] ?? null),
                'interrupcion_fin' => self::normalizeTime($row['interrupcion_fin'] ?? null),
                'puede_salir' => (bool) ($row['puede_salir'] ?? false),
                'reposo_minutos' => max(0, (int) ($row['reposo_minutos'] ?? 0)),
            ];

            $item['efectivas_minutos'] = self::effectiveMinutes($item);

            $normalized[$day] = $item;
        }

        return $normalized;
    }

    public static function effectiveMinutes(array $day): int
    {
        if (! ($day['labora'] ?? false)) {
            return 0;
        }

        $entrada = self::timeToMinutes($day['entrada'] ?? null);
        $salida = self::timeToMinutes($day['salida'] ?? null);

        if ($entrada === null || $salida === null) {
            return 0;
        }

        if ($salida <= $entrada) {
            $salida += 1440;
        }

        $minutes = max(0, $salida - $entrada);
        $reposo = max(0, (int) ($day['reposo_minutos'] ?? 0));

        // Interruptions are part of the effective journey; only reposo is
        // subtracted when the employee may leave, or added otherwise.
        return max(0, ($day['puede_salir'] ?? false) ? $minutes - $reposo : $minutes + $reposo);
    }

    public static function totalMinutes(array $schedule): int
    {
        $normalized = self::normalize($schedule);

        return array_sum(array_map(
            fn (array $day): int => (int) ($day['efectivas_minutos'] ?? 0),
            $normalized,
        ));
    }

    public static function formatMinutes(int $minutes): string
    {
        $minutes = max(0, $minutes);

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public static function normalizeTime(mixed $time): ?string
    {
        $minutes = self::timeToMinutes($time);

        if ($minutes === null) {
            return null;
        }

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public static function timeToMinutes(mixed $time): ?int
    {
        if (! is_string($time)) {
            return null;
        }

        $time = trim($time);

        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $time, $matches) !== 1) {
            return null;
        }

        $hours = (int) $matches[1];
        $minutes = (int) $matches[2];

        if ($hours > 23 || $minutes > 59) {
            return null;
        }

        return ($hours * 60) + $minutes;
    }
}
