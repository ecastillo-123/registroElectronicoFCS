<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Applies the multi-tenant schema adjustments to a tenant database.
 *
 * Fresh tenant databases already receive the final schema from the baseline
 * migrations, so every step here is idempotent and targets only legacy
 * (`checador`) databases that still contain central tables or cross-DB FKs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('work_centers') && Schema::hasColumn('work_centers', 'company_id')) {
            $this->dropForeignKeysForColumns('work_centers', ['company_id']);

            Schema::table('work_centers', function (Blueprint $table): void {
                $table->dropColumn('company_id');
            });
        }

        if (Schema::hasTable('employees') && ! Schema::hasColumn('employees', 'central_user_id')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->unsignedBigInteger('central_user_id')->nullable()->after('activo');
                $table->unique('central_user_id');
            });
        }

        $this->dropForeignKeysForColumns('devices', ['user_id']);
        $this->dropForeignKeysForColumns('check_ins', ['user_id', 'validado_por']);
        $this->dropForeignKeysForColumns('incidents', ['solicitado_por', 'aprobado_por']);
        $this->dropForeignKeysForColumns('correction_requests', ['solicitado_por', 'aprobado_por']);
        $this->dropForeignKeysForColumns('correction_actions', ['actor_user_id']);
        $this->dropForeignKeysForColumns('evidences', ['subido_por']);
        $this->dropForeignKeysForColumns('signature_receipts', ['firmante_id']);
        $this->dropForeignKeysForColumns('audit_events', ['actor_id']);
        $this->dropForeignKeysForColumns('import_batches', ['subido_por']);
    }

    public function down(): void
    {
        // Schema adjustments are not reverted automatically.
    }

    /**
     * @param  list<string>  $columns
     */
    private function dropForeignKeysForColumns(string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $foreignKeys = Schema::getForeignKeys($table);

        foreach ($foreignKeys as $foreignKey) {
            $fkColumns = $foreignKey['columns'] ?? [];
            $overlap = array_values(array_intersect($columns, $fkColumns));

            if ($overlap === []) {
                continue;
            }

            $name = $foreignKey['name'] ?? null;

            try {
                Schema::table($table, function (Blueprint $blueprint) use ($name, $overlap): void {
                    if ($name) {
                        $blueprint->dropForeign($name);
                    } else {
                        $blueprint->dropForeign($overlap);
                    }
                });
            } catch (Throwable) {
                Schema::table($table, function (Blueprint $blueprint) use ($overlap): void {
                    $blueprint->dropForeign($overlap);
                });
            }
        }
    }
};
