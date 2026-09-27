<?php

declare(strict_types=1);

namespace Tests;

use App\Enums\DatabaseType;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Throwable;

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
     * Release the per-tenant SQLite files before the application is torn down.
     *
     * The dynamic `primary` / `operational` connections point at files under the
     * testing storage root. Closing them *before* the directory is removed is
     * required on Windows, where an open SQLite handle (WAL sidecars included)
     * makes the unlink fail and PHP turns the resulting warning into an
     * ErrorException — surfacing as an opaque, misattributed test failure rather
     * than a clear one. Production teardown does the same thing
     * (see {@see \App\Actions\Tenants\DeleteTenant}).
     */
    protected function tearDown(): void
    {
        if (isset($this->app)) {
            foreach ([DatabaseType::PRIMARY, DatabaseType::OPERATIONAL] as $type) {
                try {
                    $this->app->make(TenantConnectionManager::class)->forget($type);
                } catch (Throwable) {
                    // The connection may never have been opened in this test.
                }
            }
        }

        // Only ever this process's own root, and never fail teardown over it.
        try {
            File::deleteDirectory($this->tenantStorageRoot());
        } catch (Throwable) {
            // A parallel sibling or a locked sidecar must not fail the test.
        }

        parent::tearDown();
    }

    /**
     * The tenant storage root for *this* test process.
     *
     * Pest/Laravel parallel testing runs several processes against the same
     * checkout, so a single shared tenant directory would let one worker delete
     * the files another is still using. `TEST_TOKEN` is injected per worker;
     * falls back to a single root for a serial run.
     */
    protected function tenantStorageRoot(): string
    {
        $token = $_ENV['TEST_TOKEN'] ?? $_SERVER['TEST_TOKEN'] ?? getenv('TEST_TOKEN') ?: null;

        $root = storage_path('framework/testing/tenants');

        return is_string($token) && $token !== '' ? $root.'/'.$token : $root;
    }

    /**
     * Keep every tenant file (SQLite primary/operational databases) inside the
     * test storage directory so the developer's real storage/app/tenants tree
     * is never touched.
     */
    private function useTestingTenantStorage(): void
    {
        config()->set('tenancy.storage_path', $this->tenantStorageRoot());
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
