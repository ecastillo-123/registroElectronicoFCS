<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\CheckIn;
use App\Models\Employee;
use App\Services\ClasificadorHorario;
use Carbon\Carbon;
use Tests\TestCase;

class ClasificadorHorarioTest extends TestCase
{
    public function test_entrada_temprano(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 07:30:00'), 'entrada');

        $this->assertSame(CheckIn::CLASIFICACION_TEMPRANO, $resultado);
    }

    public function test_entrada_a_tiempo(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 08:00:00'), 'entrada');

        $this->assertSame(CheckIn::CLASIFICACION_A_TIEMPO, $resultado);
    }

    public function test_entrada_tarde(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 08:01:00'), 'entrada');

        $this->assertSame(CheckIn::CLASIFICACION_TARDE, $resultado);
    }

    public function test_salida_temprana(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 15:30:00'), 'salida');

        $this->assertSame(CheckIn::CLASIFICACION_SALIDA_TEMPRANA, $resultado);
    }

    public function test_salida_a_tiempo(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 16:00:00'), 'salida');

        $this->assertSame(CheckIn::CLASIFICACION_A_TIEMPO, $resultado);
    }

    public function test_salida_tarde(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 16:01:00'), 'salida');

        $this->assertSame(CheckIn::CLASIFICACION_SALIDA_TARDE, $resultado);
    }

    public function test_dentro_de_la_ventana_de_descanso_devuelve_descanso(): void
    {
        $employee = $this->employee([
            'hora_entrada' => '08:00:00',
            'hora_salida' => '16:00:00',
            'descanso_inicio' => '12:00:00',
            'descanso_fin' => '13:00:00',
        ]);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 12:30:00'), 'entrada');

        $this->assertSame(CheckIn::CLASIFICACION_DESCANSO, $resultado);
    }

    public function test_limite_inferior_de_ventana_de_descanso_es_inclusivo(): void
    {
        $employee = $this->employee([
            'hora_entrada' => '08:00:00',
            'hora_salida' => '16:00:00',
            'descanso_inicio' => '12:00:00',
            'descanso_fin' => '13:00:00',
        ]);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 11:30:00'), 'entrada');

        $this->assertSame(CheckIn::CLASIFICACION_DESCANSO, $resultado);
    }

    public function test_limite_superior_de_ventana_de_descanso_es_inclusivo(): void
    {
        $employee = $this->employee([
            'hora_entrada' => '08:00:00',
            'hora_salida' => '16:00:00',
            'descanso_inicio' => '12:00:00',
            'descanso_fin' => '13:00:00',
        ]);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 13:30:00'), 'entrada');

        $this->assertSame(CheckIn::CLASIFICACION_DESCANSO, $resultado);
    }

    public function test_fuera_de_la_ventana_de_descanso_se_clasifica_por_tipo(): void
    {
        $employee = $this->employee([
            'hora_entrada' => '08:00:00',
            'hora_salida' => '16:00:00',
            'descanso_inicio' => '12:00:00',
            'descanso_fin' => '13:00:00',
        ]);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 11:00:00'), 'entrada');

        $this->assertSame(CheckIn::CLASIFICACION_TARDE, $resultado);
    }

    public function test_empleado_sin_horario_devuelve_null(): void
    {
        $employee = $this->employee([]);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 08:00:00'), 'entrada');

        $this->assertNull($resultado);
    }

    public function test_turno_nocturno_entrada_tarde_despues_de_la_medianoche(): void
    {
        $employee = $this->employee(['hora_entrada' => '22:00:00', 'hora_salida' => '06:00:00']);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 23:00:00'), 'entrada');

        $this->assertSame(CheckIn::CLASIFICACION_TARDE, $resultado);
    }

    public function test_turno_nocturno_salida_temprana_antes_de_la_medianoche(): void
    {
        $employee = $this->employee(['hora_entrada' => '22:00:00', 'hora_salida' => '06:00:00']);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-16 05:00:00'), 'salida');

        $this->assertSame(CheckIn::CLASIFICACION_SALIDA_TEMPRANA, $resultado);
    }

    public function test_turno_nocturno_entrada_temprana_antes_del_inicio(): void
    {
        $employee = $this->employee(['hora_entrada' => '22:00:00', 'hora_salida' => '06:00:00']);

        $resultado = ClasificadorHorario::clasificar($employee, Carbon::parse('2026-09-15 21:30:00'), 'entrada');

        $this->assertSame(CheckIn::CLASIFICACION_TEMPRANO, $resultado);
    }

    public function test_desviacion_devuelve_cero_cuando_esta_a_tiempo(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 08:00:00'), 'entrada');

        $this->assertSame(0, $resultado);
    }

    public function test_desviacion_entrada_quince_minutos_tarde(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 08:15:00'), 'entrada');

        $this->assertSame(15, $resultado);
    }

    public function test_desviacion_entrada_setenta_minutos_tarde(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 09:10:00'), 'entrada');

        $this->assertSame(70, $resultado);
    }

    public function test_desviacion_entrada_temprana_es_positiva(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 07:30:00'), 'entrada');

        $this->assertSame(30, $resultado);
    }

    public function test_desviacion_salida_tarde(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 16:15:00'), 'salida');

        $this->assertSame(15, $resultado);
    }

    public function test_desviacion_salida_temprana(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 15:45:00'), 'salida');

        $this->assertSame(15, $resultado);
    }

    public function test_desviacion_turno_nocturno_entrada_tarde(): void
    {
        $employee = $this->employee(['hora_entrada' => '22:00:00', 'hora_salida' => '06:00:00']);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 23:00:00'), 'entrada');

        $this->assertSame(60, $resultado);
    }

    public function test_desviacion_turno_nocturno_salida_temprana(): void
    {
        $employee = $this->employee(['hora_entrada' => '22:00:00', 'hora_salida' => '06:00:00']);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-16 05:00:00'), 'salida');

        $this->assertSame(60, $resultado);
    }

    public function test_desviacion_dentro_de_la_ventana_de_descanso_devuelve_null(): void
    {
        $employee = $this->employee([
            'hora_entrada' => '08:00:00',
            'hora_salida' => '16:00:00',
            'descanso_inicio' => '12:00:00',
            'descanso_fin' => '13:00:00',
        ]);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 12:30:00'), 'entrada');

        $this->assertNull($resultado);
    }

    public function test_desviacion_empleado_sin_horario_devuelve_null(): void
    {
        $employee = $this->employee([]);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 08:00:00'), 'entrada');

        $this->assertNull($resultado);
    }

    public function test_desviacion_tipo_desconocido_devuelve_null(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);

        $resultado = ClasificadorHorario::desviacionMinutos($employee, Carbon::parse('2026-09-15 08:15:00'), 'pausa');

        $this->assertNull($resultado);
    }

    public function test_detalle_muestra_temprano_por_minutos(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_ENTRADA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_TEMPRANO,
            'fecha_dispositivo' => Carbon::parse('2026-09-15 07:40:00'),
        ]);

        $this->assertSame('Temprano por 20min', $checkIn->clasificacion_horario_detalle);
    }

    public function test_detalle_muestra_temprano_por_hora_y_minutos(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_ENTRADA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_TEMPRANO,
            'fecha_dispositivo' => Carbon::parse('2026-09-15 06:50:00'),
        ]);

        $this->assertSame('Temprano por 1hr 10min', $checkIn->clasificacion_horario_detalle);
    }

    public function test_detalle_muestra_tarde_por_minutos(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_ENTRADA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_TARDE,
            'fecha_dispositivo' => Carbon::parse('2026-09-15 08:15:00'),
        ]);

        $this->assertSame('Tarde por 15min', $checkIn->clasificacion_horario_detalle);
    }

    public function test_detalle_muestra_tarde_por_hora_y_minutos(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_ENTRADA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_TARDE,
            'fecha_dispositivo' => Carbon::parse('2026-09-15 09:10:00'),
        ]);

        $this->assertSame('Tarde por 1hr 10min', $checkIn->clasificacion_horario_detalle);
    }

    public function test_detalle_muestra_hora_exacta_sin_minutos(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_ENTRADA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_TARDE,
            'fecha_dispositivo' => Carbon::parse('2026-09-15 09:00:00'),
        ]);

        $this->assertSame('Tarde por 1hr', $checkIn->clasificacion_horario_detalle);
    }

    public function test_detalle_muestra_salida_tarde(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_SALIDA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_SALIDA_TARDE,
            'fecha_dispositivo' => Carbon::parse('2026-09-15 16:15:00'),
        ]);

        $this->assertSame('Salida tarde por 15min', $checkIn->clasificacion_horario_detalle);
    }

    public function test_detalle_muestra_salida_temprana(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_SALIDA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_SALIDA_TEMPRANA,
            'fecha_dispositivo' => Carbon::parse('2026-09-15 15:45:00'),
        ]);

        $this->assertSame('Salida temprana por 15min', $checkIn->clasificacion_horario_detalle);
    }

    public function test_detalle_usa_created_at_cuando_no_hay_fecha_dispositivo(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_ENTRADA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_TARDE,
            'created_at' => Carbon::parse('2026-09-15 08:15:00'),
        ]);

        $this->assertSame('Tarde por 15min', $checkIn->clasificacion_horario_detalle);
    }

    public function test_detalle_cae_al_label_plano_cuando_el_horario_cambio(): void
    {
        $employee = $this->employee(['hora_entrada' => '10:00:00', 'hora_salida' => '18:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_ENTRADA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_TARDE,
            'fecha_dispositivo' => Carbon::parse('2026-09-15 08:15:00'),
        ]);

        $this->assertSame('Tarde', $checkIn->clasificacion_horario_detalle);
    }

    public function test_detalle_no_agrega_desviacion_a_clasificaciones_sin_desviacion(): void
    {
        $employee = $this->employee(['hora_entrada' => '08:00:00', 'hora_salida' => '16:00:00']);
        $checkIn = $this->checkIn($employee, [
            'tipo' => CheckIn::TIPO_ENTRADA,
            'clasificacion_horario' => CheckIn::CLASIFICACION_A_TIEMPO,
            'fecha_dispositivo' => Carbon::parse('2026-09-15 08:00:00'),
        ]);

        $this->assertSame('A tiempo', $checkIn->clasificacion_horario_detalle);
    }

    private function employee(array $atributos): Employee
    {
        return new Employee(array_merge([
            'numero_empleado' => 'EMP-TEST',
            'nombre' => 'Test',
            'apellido_paterno' => 'Test',
        ], $atributos));
    }

    private function checkIn(Employee $employee, array $atributos): CheckIn
    {
        $checkIn = new CheckIn;
        $checkIn->setRelation('employee', $employee);

        foreach ($atributos as $atributo => $valor) {
            $checkIn->{$atributo} = $valor;
        }

        return $checkIn;
    }
}
