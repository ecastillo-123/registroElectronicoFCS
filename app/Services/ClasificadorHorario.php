<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CheckIn;
use App\Models\Employee;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class ClasificadorHorario
{
    private const MINUTOS_DIA = 1440;

    public static function clasificar(?Employee $employee, CarbonInterface $fechaHora, string $tipo): ?string
    {
        $contexto = self::contextoComparacion($employee, $fechaHora);

        if ($contexto === null) {
            return null;
        }

        if ($contexto['enDescanso']) {
            return CheckIn::CLASIFICACION_DESCANSO;
        }

        return match ($tipo) {
            'entrada' => match (true) {
                $contexto['minutosComparacion'] < $contexto['entrada'] => CheckIn::CLASIFICACION_TEMPRANO,
                $contexto['minutosComparacion'] === $contexto['entrada'] => CheckIn::CLASIFICACION_A_TIEMPO,
                default => CheckIn::CLASIFICACION_TARDE,
            },
            'salida' => match (true) {
                $contexto['minutosComparacion'] < $contexto['salidaComparacion'] => CheckIn::CLASIFICACION_SALIDA_TEMPRANA,
                $contexto['minutosComparacion'] === $contexto['salidaComparacion'] => CheckIn::CLASIFICACION_A_TIEMPO,
                default => CheckIn::CLASIFICACION_SALIDA_TARDE,
            },
            default => null,
        };
    }

    /**
     * Absolute number of minutes the check-in deviates from the scheduled time for the given type.
     *
     * Returns null when it cannot be computed: no employee, missing schedule, unknown type,
     * or when the timestamp falls inside the break window (classes as "descanso").
     */
    public static function desviacionMinutos(?Employee $employee, CarbonInterface $fechaHora, string $tipo): ?int
    {
        $contexto = self::contextoComparacion($employee, $fechaHora);

        if ($contexto === null || $contexto['enDescanso']) {
            return null;
        }

        return match ($tipo) {
            'entrada' => abs($contexto['minutosComparacion'] - $contexto['entrada']),
            'salida' => abs($contexto['minutosComparacion'] - $contexto['salidaComparacion']),
            default => null,
        };
    }

    /**
     * Resolves the normalized comparison values shared by classification and deviation math.
     *
     * @return array{minutosComparacion: int, entrada: int, salida: int, salidaComparacion: int, enDescanso: bool}|null
     */
    private static function contextoComparacion(?Employee $employee, CarbonInterface $fechaHora): ?array
    {
        if ($employee === null || $employee->hora_entrada === null || $employee->hora_salida === null) {
            return null;
        }

        $minutos = self::minutosDesdeMedianoche($fechaHora);
        $entrada = self::horaAMinutos((string) $employee->hora_entrada);
        $salida = self::horaAMinutos((string) $employee->hora_salida);
        $esNocturno = $salida <= $entrada;
        $enDescanso = false;

        if ($employee->descanso_inicio !== null && $employee->descanso_fin !== null) {
            $descansoInicio = self::horaAMinutos((string) $employee->descanso_inicio);
            $descansoFin = self::horaAMinutos((string) $employee->descanso_fin);

            $ventanaInicio = self::normalizarMinutos($descansoInicio - 30);
            $ventanaFin = self::normalizarMinutos($descansoFin + 30);

            if (self::estaEnVentana($minutos, $entrada, $salida) && self::estaEnVentana($minutos, $ventanaInicio, $ventanaFin)) {
                $enDescanso = true;
            }
        }

        $minutosComparacion = $minutos;
        $salidaComparacion = $salida;

        if ($esNocturno) {
            if ($minutosComparacion <= $salida) {
                $minutosComparacion += self::MINUTOS_DIA;
            }
            $salidaComparacion += self::MINUTOS_DIA;
        }

        return [
            'minutosComparacion' => $minutosComparacion,
            'entrada' => $entrada,
            'salida' => $salida,
            'salidaComparacion' => $salidaComparacion,
            'enDescanso' => $enDescanso,
        ];
    }

    private static function minutosDesdeMedianoche(CarbonInterface $fechaHora): int
    {
        return ($fechaHora->hour * 60) + $fechaHora->minute;
    }

    private static function horaAMinutos(string $hora): int
    {
        $carbon = Carbon::parse($hora);

        return ($carbon->hour * 60) + $carbon->minute;
    }

    private static function normalizarMinutos(int $minutos): int
    {
        return (($minutos % self::MINUTOS_DIA) + self::MINUTOS_DIA) % self::MINUTOS_DIA;
    }

    private static function estaEnVentana(int $minutos, int $inicio, int $fin): bool
    {
        if ($inicio <= $fin) {
            return $minutos >= $inicio && $minutos <= $fin;
        }

        return $minutos >= $inicio || $minutos <= $fin;
    }
}
