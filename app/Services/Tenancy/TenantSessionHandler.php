<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Http\Middleware\ConfigureSessionContext;
use App\Services\Monitoring\RequestMetrics;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Session\DatabaseSessionHandler;

/**
 * Records and enforces tenant ownership for database sessions.
 *
 * `tenant_sessions` lives on the central connection alongside every other
 * tenant's sessions, so a row cannot otherwise be traced back to the tenant that
 * owns it. With `tenant_id` present, the central registry can list and revoke a
 * specific tenant's sessions with a single indexed delete.
 *
 * Ownership is resolved at query and write time rather than captured in the
 * constructor, so a reused handler cannot retain a previous request's tenant.
 *
 * The host-derived request attribute survives context teardown and is available
 * before session reading. Unattributed sessions cannot be read or modified.
 */
final class TenantSessionHandler extends DatabaseSessionHandler
{
    public function __construct(
        ConnectionInterface $connection,
        string $table,
        int $minutes,
        Container $container,
    ) {
        parent::__construct($connection, $table, $minutes, $container);
    }

    /**
     * @param  string  $data
     * @return array<string, mixed>
     */
    protected function getDefaultPayload($data): array
    {
        $payload = parent::getDefaultPayload($data);

        if (! $this->isTenantStore()) {
            return $payload;
        }

        return array_merge($payload, [
            'tenant_id' => $this->tenantId(),
        ]);
    }

    protected function getQuery()
    {
        $query = parent::getQuery();

        if (! $this->isTenantStore()) {
            return $query;
        }

        $tenantId = $this->tenantId();

        return $tenantId === null ? $query->whereRaw('1 = 0') : $query->where('tenant_id', $tenantId);
    }

    protected function performUpdate($sessionId, $payload): int
    {
        if (! $this->isTenantStore() || ! config('monitoring.request_metrics')) {
            return parent::performUpdate($sessionId, $payload);
        }

        $startedAt = hrtime(true);
        try {
            return parent::performUpdate($sessionId, $payload);
        } finally {
            $duration = (int) ceil((hrtime(true) - $startedAt) / 1_000_000);
            $request = $this->container->make('request');
            $request->attributes->set(RequestMetrics::SESSION_UPDATE_DURATION, $duration);
        }
    }

    private function isTenantStore(): bool
    {
        return $this->table === $this->container->make('config')->get('session.tables.tenant');
    }

    private function tenantId(): ?string
    {
        $request = $this->container->make('request');

        if ($request->attributes->has(ConfigureSessionContext::TENANT_ID_ATTRIBUTE)) {
            return $request->attributes->get(ConfigureSessionContext::TENANT_ID_ATTRIBUTE);
        }

        return $this->container->make(TenantContext::class)->tenant()?->id;
    }
}
