<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Contracts\Container\Container;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\Queue;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Carries the tenant identity with every queued job and rebuilds it on the
 * worker (Step 12.3 / Spec §36).
 *
 * Dispatch side — a `Queue::createPayloadUsing` hook appends `tenant_ulid`
 * (and, when a operational database is selected, `operational_database_ulid`) to every payload created
 * while a tenant is resolved. Central jobs get no tenant identity at all.
 *
 * Worker side — `JobProcessing` re-resolves the tenant from the central
 * registry *by ULID*, reconnects `primary` (and `operational`), and
 * `JobProcessed` / `JobExceptionOccurred` / `JobFailed` clear the contexts and
 * database bindings so the next job on the same worker process starts clean.
 * Synchronous jobs inherit the caller's context and open transactions.
 *
 * Registered as an application **singleton**: the static payload hook and the
 * queue event listeners must exist exactly once per process. The contexts are
 * therefore resolved lazily from the container on every access — a singleton
 * holding a request-scoped context would leak that request's tenant into the
 * next one (Octane / `queue:work` safety, Spec §22).
 */
final class TenantAwareQueue
{
    /**
     * Payload key carrying the tenant ULID.
     */
    public const TENANT_PAYLOAD_KEY = 'tenant_ulid';

    /**
     * Payload key carrying the selected operational database ULID.
     */
    public const OPERATIONAL_DATABASE_PAYLOAD_KEY = 'operational_database_ulid';

    private bool $registered = false;

    public function __construct(
        private Container $app,
        private QueueManager $queue,
    ) {}

    /**
     * Register the dispatch-time payload hook and the worker-side listeners.
     *
     * Safe to call repeatedly: registration happens once per process.
     */
    public function register(): void
    {
        if ($this->registered) {
            return;
        }

        $this->registered = true;

        // Dispatch side (Spec §36: "attach tenant_ulid to job payload").
        Queue::createPayloadUsing(function (?string $connection, ?string $queue): array {
            if ($connection === 'operational-migrations') {
                return [];
            }
            $tenant = $this->tenantContext()->tenant();

            if ($tenant === null) {
                return [];
            }

            $payload = [self::TENANT_PAYLOAD_KEY => (string) $tenant->id];

            $operationalDatabase = $this->operationalDatabaseContext()->operationalDatabase();

            if ($operationalDatabase !== null) {
                $payload[self::OPERATIONAL_DATABASE_PAYLOAD_KEY] = (string) $operationalDatabase->id;
            }

            return $payload;
        });

        // Worker side (Spec §36: "Queue::before reads tenant_ulid, calls
        // TenantContext::setTenant, reconnects primary").
        $this->queue->before(function (JobProcessing $event): void {
            if (! $event->job instanceof SyncJob) {
                $this->restoreFromPayload($event->job->payload());
            }
        });

        $clear = function (JobProcessed|JobExceptionOccurred|JobFailed $event): void {
            if (! $event->job instanceof SyncJob) {
                $this->clearWorkerContext();
            }
        };

        $this->queue->after($clear);
        $this->queue->exceptionOccurred($clear);
        $this->queue->failing($clear);
    }

    /**
     * Re-establish the tenancy context from a job payload (Step 12.3).
     *
     * @param  array<string, mixed>  $payload
     * @return bool whether a tenant was restored (false for central jobs)
     */
    public function restoreFromPayload(array $payload): bool
    {
        // Reset before restoration too: never depend on a previous job having
        // emitted its cleanup event, or on the next job selecting both databases.
        $this->clearWorkerContext();

        try {
            if (! array_key_exists(self::TENANT_PAYLOAD_KEY, $payload)) {
                if (array_key_exists(self::OPERATIONAL_DATABASE_PAYLOAD_KEY, $payload)) {
                    throw new TenantException('A queued operational database requires a tenant.');
                }

                return false;
            }

            $tenantUlid = $payload[self::TENANT_PAYLOAD_KEY];

            if (! is_string($tenantUlid) || ! Str::isUlid($tenantUlid)) {
                throw new TenantException('The queued tenant identifier is invalid.');
            }

            $tenant = Tenant::query()->find($tenantUlid);

            if (! $tenant instanceof Tenant || ! $tenant->isActive()) {
                throw new TenantException('The queued tenant is unavailable.');
            }

            $this->tenantContext()->setTenant($tenant);
            $this->connections()->initializeTenant($tenant);
            DB::connection('primary')->getPdo();

            if (array_key_exists(self::OPERATIONAL_DATABASE_PAYLOAD_KEY, $payload)) {
                $operationalDatabaseUlid = $payload[self::OPERATIONAL_DATABASE_PAYLOAD_KEY];

                if (! is_string($operationalDatabaseUlid) || ! Str::isUlid($operationalDatabaseUlid)) {
                    throw new TenantException('The queued operational database identifier is invalid.');
                }

                $operationalDatabase = $tenant->databases()
                    ->where('type', DatabaseType::OPERATIONAL)
                    ->where('status', DatabaseStatus::ACTIVE)
                    ->whereKey($operationalDatabaseUlid)
                    ->first();

                if ($operationalDatabase === null) {
                    throw new TenantException('The queued operational database is unavailable.');
                }

                $this->connections()->initialize($operationalDatabase);
                DB::connection('operational')->getPdo();
                $this->operationalDatabaseContext()->setOperationalDatabase($operationalDatabase);
            }

            $this->applyScope();

            return true;
        } catch (Throwable $exception) {
            // Restoration may have opened primary before operational failed.
            $this->clearWorkerContext();

            throw $exception;
        }
    }

    private function clearWorkerContext(): void
    {
        $this->tenantContext()->clear();
        $this->operationalDatabaseContext()->clear();
        $this->connections()->reset(DatabaseType::PRIMARY);
        $this->connections()->reset(DatabaseType::OPERATIONAL);
        $this->applyScope();
    }

    private function applyScope(): void
    {
        $this->app->make(TenantAwareCacheManager::class)->apply();
        $this->app->make(TenantAwareStorageManager::class)->apply();
    }

    private function tenantContext(): TenantContext
    {
        return $this->app->make(TenantContext::class);
    }

    private function operationalDatabaseContext(): OperationalDatabaseContext
    {
        return $this->app->make(OperationalDatabaseContext::class);
    }

    private function connections(): TenantConnectionManager
    {
        return $this->app->make(TenantConnectionManager::class);
    }
}
