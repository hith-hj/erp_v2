<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;

abstract class TestCase extends BaseTestCase
{
    /**
     * Boot the application, pin the tenancy connections to isolated
     * in-memory SQLite databases, and migrate the central (Phase 2) and
     * primary (Phase 5) schemas for every test. A fresh application gives
     * each test a fresh :memory: database, so no state leaks between tests
     * and the development database is never touched.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->configureTenancyConnections();
        $this->useTestingTenantStorage();
        $this->migrateTenancySchemas();
    }

    /**
     * Keep every tenant file (SQLite primary/operational databases) inside the
     * test storage directory so the developer's real storage/app/tenants tree
     * is never touched.
     */
    private function useTestingTenantStorage(): void
    {
        config()->set('tenancy.storage_path', storage_path('framework/testing/tenants'));
    }

    /**
     * Force the central and primary connections onto their own in-memory
     * SQLite databases, independent of the developer's .env settings.
     */
    private function configureTenancyConnections(): void
    {
        $inMemory = [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ];

        config()->set('database.connections.central', $inMemory);
        config()->set('database.connections.primary', $inMemory);
    }

    /**
     * Run the central and primary migrations against their dedicated
     * connections (the migrator switches the default connection for the
     * duration of the command, so Schema:: calls in migration files land
     * on the right database).
     */
    private function migrateTenancySchemas(): void
    {
        Artisan::call('migrate', [
            '--database' => 'central',
            '--path' => ['database/migrations/central'],
            '--force' => true,
        ]);

        Artisan::call('migrate', [
            '--database' => 'primary',
            '--path' => ['database/migrations/primary'],
            '--force' => true,
        ]);
    }
}
