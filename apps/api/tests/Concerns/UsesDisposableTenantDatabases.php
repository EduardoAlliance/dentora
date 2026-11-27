<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

trait UsesDisposableTenantDatabases
{
    private PDO $databaseServer;

    private string $databasePrefix;

    /** @var list<string> */
    private array $createdDatabases = [];

    protected function setUpDisposableTenantDatabases(): void
    {
        $port = getenv('DENTAL_TEST_MYSQL_PORT');

        if ($port === false) {
            $this->markTestSkipped('Set DENTAL_TEST_MYSQL_PORT to an isolated local MySQL instance.');
        }

        $port = filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);

        if (! app()->environment('testing') || $port === false || $port === 3306) {
            throw new RuntimeException('Tenant database tests require APP_ENV=testing and a dedicated loopback MySQL port.');
        }

        $this->databasePrefix = 'dental_test_'.bin2hex(random_bytes(8)).'_';
        $username = getenv('DENTAL_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('DENTAL_TEST_MYSQL_PASSWORD');
        $password = $password === false ? '' : $password;
        $connection = [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => $port,
            'database' => $this->databasePrefix.'central',
            'username' => $username,
            'password' => $password,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ];

        $this->databaseServer = new PDO(
            'mysql:host=127.0.0.1;port='.$port,
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $this->beforeApplicationDestroyed(function (): void {
            try {
                tenancy()->end();
            } finally {
                DB::purge('tenant');
                DB::purge('central');

                foreach (array_reverse($this->createdDatabases) as $database) {
                    $this->databaseServer->exec("DROP DATABASE `{$database}`");
                }
            }
        });

        config([
            'database.default' => 'central',
            'database.connections.central' => $connection,
            'database.connections.dental_test_template' => $connection,
            'tenancy.database.central_connection' => 'central',
            'tenancy.database.template_tenant_connection' => 'dental_test_template',
            'tenancy.database.prefix' => $this->databasePrefix,
            'tenancy.database.suffix' => '',
            'tenancy.central_domains' => ['central.dental-suite.test'],
        ]);

        DB::purge('central');
        $this->createTestDatabase('central');
        $this->migrateTestDatabase('central', 'central', 'central');
    }

    protected function provisionTestClinic(string $slug): Tenant
    {
        $this->createTestDatabase($slug);

        $clinic = Tenant::withoutEvents(fn () => Tenant::create([
            'id' => $slug,
            'name' => 'Clinic '.$slug,
            'status' => 'active',
        ]));
        $clinic->domains()->create(['domain' => $slug.'.dental-suite.test']);

        $clinic->run(fn () => $this->migrateTestDatabase('tenant', $slug, 'tenant'));

        return $clinic;
    }

    private function createTestDatabase(string $suffix): void
    {
        if (! preg_match('/\A[a-z][a-z0-9_-]*\z/', $suffix)) {
            throw new RuntimeException('Invalid disposable schema name.');
        }

        $database = $this->databasePrefix.$suffix;
        $this->databaseServer->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->createdDatabases[] = $database;
    }

    private function migrateTestDatabase(string $connection, string $suffix, string $directory): void
    {
        $database = DB::connection($connection)->selectOne('SELECT DATABASE() AS schema_name')->schema_name;

        if ($database !== $this->databasePrefix.$suffix || ! in_array($database, $this->createdDatabases, true)) {
            throw new RuntimeException('Migration target was not created by this test.');
        }

        $status = Artisan::call('migrate', [
            '--database' => $connection,
            '--path' => 'database/migrations/'.$directory,
            '--force' => true,
        ]);

        if ($status !== 0) {
            throw new RuntimeException(Artisan::output());
        }
    }
}
