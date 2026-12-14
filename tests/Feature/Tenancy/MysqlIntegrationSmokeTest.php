<?php

namespace Tests\Feature\Tenancy;

use App\Tenancy\MysqldumpBackupDriver;
use App\Tenancy\MysqlTenantDatabaseDriver;
use PDO;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

class MysqlIntegrationSmokeTest extends TestCase
{
    private string $host;

    private string $port;

    private string $username;

    private string $password;

    protected function setUp(): void
    {
        parent::setUp();

        if (filter_var(env('TENANCY_MYSQL_SMOKE', false), FILTER_VALIDATE_BOOLEAN) !== true) {
            $this->markTestSkipped(
                'MySQL smoke tests are opt-in. Set TENANCY_MYSQL_SMOKE=1 with dedicated TENANCY_MYSQL_TEST_* credentials.'
            );
        }

        $this->host = (string) env('TENANCY_MYSQL_TEST_HOST', '127.0.0.1');
        $this->port = (string) env('TENANCY_MYSQL_TEST_PORT', '3306');
        $this->username = (string) env('TENANCY_MYSQL_TEST_USERNAME', '');
        $this->password = (string) env('TENANCY_MYSQL_TEST_PASSWORD', '');

        if ($this->username === '') {
            $this->markTestSkipped('TENANCY_MYSQL_TEST_USERNAME must be set for the opt-in MySQL smoke test.');
        }

        config([
            'tenancy.central_connection' => 'central',
            'tenancy.backup.mysqldump' => (string) env('TENANCY_MYSQL_TEST_MYSQLDUMP', 'mysqldump'),
            'tenancy.backup.mysql' => (string) env('TENANCY_MYSQL_TEST_MYSQL', 'mysql'),
            'tenancy.backup.timeout' => 60,
            'database.connections.central' => [
                'driver' => 'mysql',
                'host' => $this->host,
                'port' => $this->port,
                'database' => '',
                'username' => $this->username,
                'password' => $this->password,
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
            ],
        ]);
    }

    private function isolatedDatabaseName(): string
    {
        $name = 'checador_smoke_'.bin2hex(random_bytes(4));
        $this->assertStringStartsWith('checador_smoke_', $name);

        return $name;
    }

    public function test_mysql_driver_creates_and_drops_isolated_smoke_database(): void
    {
        $driver = new MysqlTenantDatabaseDriver;
        $database = $this->isolatedDatabaseName();

        try {
            $this->assertFalse($driver->exists($database));
            $driver->create($database);
            $this->assertTrue($driver->exists($database));
        } finally {
            $driver->drop($database);
        }

        $this->assertFalse($driver->exists($database));
    }

    public function test_mysqldump_backup_and_restore_roundtrip_on_isolated_smoke_database(): void
    {
        $finder = new ExecutableFinder;

        foreach ([
            (string) config('tenancy.backup.mysqldump'),
            (string) config('tenancy.backup.mysql'),
        ] as $binary) {
            if ($finder->find($binary) === null) {
                $this->markTestSkipped("Required MySQL binary [{$binary}] was not found on PATH.");
            }
        }

        $driver = new MysqlTenantDatabaseDriver;
        $database = $this->isolatedDatabaseName();
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tenancy-smoke-'.bin2hex(random_bytes(4)).'.sql';

        try {
            $driver->create($database);
            $pdo = new PDO(
                "mysql:host={$this->host};port={$this->port};dbname={$database};charset=utf8mb4",
                $this->username,
                $this->password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            $pdo->exec('CREATE TABLE smoke_items (id INT PRIMARY KEY, label VARCHAR(50) NOT NULL)');
            $pdo->exec("INSERT INTO smoke_items (id, label) VALUES (1, 'original')");

            $backup = new MysqldumpBackupDriver;
            $checksum = $backup->backup($database, $path);

            $this->assertFileExists($path);
            $this->assertSame(hash_file('sha256', $path), $checksum);

            $pdo->exec("UPDATE smoke_items SET label = 'changed' WHERE id = 1");
            $backup->restore($database, $path);

            $this->assertSame(
                'original',
                $pdo->query('SELECT label FROM smoke_items WHERE id = 1')->fetchColumn()
            );
        } finally {
            @unlink($path);
            $driver->drop($database);
        }
    }
}
