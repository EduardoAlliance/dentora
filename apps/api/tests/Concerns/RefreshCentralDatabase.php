<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

/**
 * Migra SOLO el esquema central (dental_central) para tests.
 *
 * El pipeline stancl (crear DB tenant) está roto (bug documentado), así
 * que los tests de PASO 2 se apoyan en la conexión central únicamente.
 */
trait RefreshCentralDatabase
{
    use RefreshDatabase {
        refreshDatabase as baseRefreshDatabase;
    }

    protected function refreshTestDatabase(): void
    {
        Artisan::call('migrate:fresh', [
            '--path' => database_path('migrations/central'),
            '--realpath' => true,
            '--force' => true,
        ]);
    }
}