<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Store leave and absence requests for collaborators, including the
     * computed number of calendar days and the authorization status.
     */
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('tipo');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->unsignedInteger('dias')->default(0);
            $table->string('estatus')->default('pendiente');
            $table->text('nota')->nullable();
            $table->timestamps();

            $table->index(['estatus', 'tipo']);
            $table->index(['fecha_inicio', 'fecha_fin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
