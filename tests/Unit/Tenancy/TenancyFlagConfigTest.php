<?php

namespace Tests\Unit\Tenancy;

use Tests\TestCase;

class TenancyFlagConfigTest extends TestCase
{
    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function loadDatabaseConfigWithEnv(array $env): array
    {
        $keys = array_keys($env);
        $original = [];

        foreach ($keys as $key) {
            $original[$key] = [
                $_ENV[$key] ?? null,
                $_SERVER[$key] ?? null,
                getenv($key),
            ];
        }

        foreach ($env as $key => $value) {
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv("{$key}={$value}");
        }

        try {
            $config = require base_path('config/database.php');
        } finally {
            foreach ($keys as $key) {
                [$envValue, $serverValue, $getenvValue] = $original[$key];

                if ($envValue === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $envValue;
                }

                if ($serverValue === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $serverValue;
                }

                if ($getenvValue === false) {
                    putenv($key);
                } else {
                    putenv("{$key}={$getenvValue}");
                }
            }
        }

        return [$config, $original];
    }

    public function test_disabling_tenancy_points_central_and_tenant_to_legacy_database(): void
    {
        [$config] = $this->loadDatabaseConfigWithEnv([
            'TENANCY_ENABLED' => 'false',
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => 'checador',
        ]);

        $this->assertSame('mysql', $config['default']);
        $this->assertSame('checador', $config['connections']['central']['database']);
        $this->assertSame('checador', $config['connections']['tenant']['database']);
    }

    public function test_enabling_tenancy_uses_separate_central_and_tenant_databases(): void
    {
        [$config] = $this->loadDatabaseConfigWithEnv([
            'TENANCY_ENABLED' => 'true',
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => 'checador',
        ]);

        $this->assertSame('central', $config['default']);
        $this->assertSame('checador_central', $config['connections']['central']['database']);
        $this->assertSame('checador', $config['connections']['tenant']['database']);
    }
}
