<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_correction_effects', function (Blueprint $table): void {
            $table->string('tipo_anterior')->nullable()->after('fecha_hora');
            $table->timestamp('fecha_hora_anterior')->nullable()->after('tipo_anterior');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_correction_effects', function (Blueprint $table): void {
            $table->dropColumn(['tipo_anterior', 'fecha_hora_anterior']);
        });
    }
};
