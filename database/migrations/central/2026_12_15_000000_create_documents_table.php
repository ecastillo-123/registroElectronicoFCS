<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 100)->unique();
            $table->string('titulo', 255);
            $table->text('descripcion')->nullable();
            $table->string('archivo_path', 255)->nullable();
            $table->string('nombre_original', 255)->nullable();
            $table->boolean('activo')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();

        DB::table('documents')->insert([
            [
                'clave' => 'manual-institucional',
                'titulo' => 'Manual Institucional',
                'descripcion' => 'Manual institucional de operación y consulta para el personal.',
                'archivo_path' => null,
                'nombre_original' => 'manual-institucional.pdf',
                'activo' => true,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'clave' => 'convenio-acuse-individual',
                'titulo' => 'Convenio Acuse Individual',
                'descripcion' => 'Formato de convenio y acuse individual para el colaborador.',
                'archivo_path' => null,
                'nombre_original' => 'convenio-acuse-individual.pdf',
                'activo' => true,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'clave' => 'aviso-privacidad',
                'titulo' => 'Aviso de privacidad',
                'descripcion' => 'Aviso de privacidad sobre el tratamiento de datos personales.',
                'archivo_path' => null,
                'nombre_original' => 'aviso-de-privacidad.pdf',
                'activo' => true,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
