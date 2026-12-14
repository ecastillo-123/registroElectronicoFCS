<?php

namespace App\Console\Commands;

use App\Tenancy\LegacyMigrationService;
use Illuminate\Console\Command;

class MigrateLegacyDatabase extends Command
{
    protected $signature = 'tenancy:migrate-legacy
                            {--dry-run : Ejecuta prechecks, backup y reporte sin mutar datos}
                            {--restore= : Ruta del backup a restaurar}
                            {--checksum= : SHA-256 esperado del backup a restaurar}';

    protected $description = 'Migra la base legada checador como primer tenant (Federación Centro Sur)';

    public function handle(LegacyMigrationService $service): int
    {
        $restorePath = $this->option('restore');

        if (filled($restorePath)) {
            $checksum = (string) $this->option('checksum');

            if ($checksum === '') {
                $this->error('Debes indicar --checksum para restaurar un backup.');

                return self::FAILURE;
            }

            try {
                $service->restoreBackup((string) $restorePath, $checksum);
                $this->info('Backup restaurado correctamente.');

                return self::SUCCESS;
            } catch (\Throwable $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        }

        $dryRun = (bool) $this->option('dry-run');

        try {
            $result = $service->migrate($dryRun);
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line('Backup: '.$result['backup']['path'].' (sha256 '.$result['backup']['checksum'].', verificado)');
        $this->line('Conteos: '.json_encode($result['report']['counts'], JSON_UNESCAPED_UNICODE));

        if (($result['report']['orphans'] ?? []) !== []) {
            $this->line('Huérfanos: '.json_encode($result['report']['orphans']));
        }

        if ($result['applied']) {
            $company = $result['company'];
            $this->info("Migración completada: {$company->nombre} ({$company->slug} / {$company->db_name}). Usuarios migrados: {$result['users_migrated']}.");
        } else {
            $this->info('Dry-run completado: no se mutaron datos.');
        }

        return self::SUCCESS;
    }
}
