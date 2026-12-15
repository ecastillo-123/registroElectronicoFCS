<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->string('rfc', 13)->nullable();
            $table->string('curp', 18)->nullable();
            $table->string('sexo', 10)->nullable();
            $table->decimal('salario_diario', 10, 2)->nullable();
            $table->string('zona_salarial', 40)->nullable();
            $table->string('edad_condicion', 20)->nullable();
            $table->string('jornada_pactada', 20)->nullable();
            $table->json('horario_pactado')->nullable();
            $table->string('estado_gestacion', 20)->nullable();
            $table->date('fecha_probable_parto')->nullable();
            $table->date('fecha_real_parto')->nullable();
            $table->unsignedTinyInteger('semanas_prenatales_transferidas')->nullable();
            $table->string('tipo_licencia', 60)->nullable();
            $table->date('fecha_lactancia')->nullable();
            $table->date('fecha_adopcion')->nullable();
            $table->boolean('peligro_salud')->nullable()->default(false);
            $table->date('fecha_permiso_paternidad')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn([
                'rfc',
                'curp',
                'sexo',
                'salario_diario',
                'zona_salarial',
                'edad_condicion',
                'jornada_pactada',
                'horario_pactado',
                'estado_gestacion',
                'fecha_probable_parto',
                'fecha_real_parto',
                'semanas_prenatales_transferidas',
                'tipo_licencia',
                'fecha_lactancia',
                'fecha_adopcion',
                'peligro_salud',
                'fecha_permiso_paternidad',
            ]);
        });
    }
};
