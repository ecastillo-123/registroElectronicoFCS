<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link an incident to the workday record (check-in) it refers to.
     *
     * The link is optional and survives the deletion of the record: an incident such
     * as "registro_faltante" is precisely about a workday record that does not exist,
     * so requiring the reference would make those incidents impossible to register.
     */
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table): void {
            $table->foreignId('check_in_id')
                ->nullable()
                ->after('employee_id')
                ->constrained('check_ins')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('incidents', function (Blueprint $table): void {
            $table->dropForeign(['check_in_id']);
            $table->dropColumn('check_in_id');
        });
    }
};
