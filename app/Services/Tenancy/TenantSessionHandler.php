<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Session\DatabaseSessionHandler;

/**
 * Stamps the owning tenant onto every session row it writes.
 *
 * `tenant_sessions` lives on the central connection alongside every other
 * tenant's sessions, so a row cannot otherwise be traced back to the tenant that
 * owns it. With `tenant_id` present, the central registry can list and revoke a
 * specific tenant's sessions with a single indexed delete.
 *
 * The tenant is read from {@see TenantContext} at write time rather than
 * captured in the constructor, because the session store is resolved once and
 * reused: a captured context would be stale on the next request in a
 * long-lived process (Octane, `queue:work`) and wrong under the in-process
 * test harness.
 *
 * A session written before the tenant was identified (or on the central host,
 * which uses a different table) records a null tenant rather than failing —
 * this is an attribution aid, not a security boundary.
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

        $tenant = $this->container->make(TenantContext::class)->tenant();

        return array_merge($payload, [
            'tenant_id' => $tenant?->id,
        ]);
    }
}
