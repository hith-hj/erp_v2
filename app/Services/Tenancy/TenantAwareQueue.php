<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Contracts\Container\Container;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Queue;
use Illuminate\Queue\QueueManager;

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
 * `JobProcessed` / `JobExceptionOccurred` / `JobFailed` clear the contexts so
 * the next job on the same long-lived worker process starts clean.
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
        Queue::createPayloadUsing(function (?string $connection, string $queue): array {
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
            $this->restoreFromPayload($event->job->payload());
        });

        $clear = function (): void {
            $this->tenantContext()->clear();
            $this->operationalDatabaseContext()->clear();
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
        $tenantUlid = $payload[self::TENANT_PAYLOAD_KEY] ?? null;

        if (! is_string($tenantUlid) || $tenantUlid === '') {
            // Central job: TenantContext stays null, `primary` untouched.
            return false;
        }

        $tenant = Tenant::query()->find($tenantUlid);

        if (! $tenant instanceof Tenant) {
            return false;
        }

        $this->tenantContext()->setTenant($tenant);

        // Fail loudly when the tenant's primary database is gone: a job must
        // never silently run against another tenant's data (Spec §27).
        $this->connections()->initializeTenant($tenant);

        $operationalDatabaseUlid = $payload[self::OPERATIONAL_DATABASE_PAYLOAD_KEY] ?? null;

        if (! is_string($operationalDatabaseUlid) || $operationalDatabaseUlid === '') {
            return true;
        }

        // Re-resolved and re-validated on the worker: the payload is data from
        // outside, so it only ever selects among this tenant's own databases.
        $operationalDatabase = $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE)
            ->whereKey($operationalDatabaseUlid)
            ->first();

        if ($operationalDatabase !== null) {
            $this->connections()->initialize($operationalDatabase);
            $this->operationalDatabaseContext()->setOperationalDatabase($operationalDatabase);
        }

        return true;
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
