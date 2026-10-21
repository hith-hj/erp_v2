<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\Central\Tenant;
use Illuminate\Database\DatabaseManager;

/**
 * Central-side management of tenant sessions.
 *
 * `tenant_sessions` is a single table on the central connection shared by every
 * tenant, and its `user_id` is a logical reference into whichever tenant
 * database the session was minted against. That means the central registry
 * cannot, on its own, answer "which sessions belong to Globex?" — it would have
 * to open every tenant's database to find out.
 *
 * The `tenant_id` column removes that need: ownership is recorded on the row at
 * write time, so counting and revoking a tenant's sessions is one indexed query
 * against the central registry. This is what makes it possible to sign a tenant
 * out centrally — for example when a plan is suspended or a tenant is deleted —
 * without a connection to the tenant's own database.
 */
final class TenantSessionManager
{
    public function __construct(private DatabaseManager $db) {}

    /**
     * How many live sessions a tenant currently has.
     */
    public function countFor(Tenant $tenant): int
    {
        return $this->connection()->table($this->table())->where('tenant_id', $tenant->id)->count();
    }

    /**
     * Revoke every session belonging to a tenant.
     *
     * @return int the number of sessions removed
     */
    public function revokeFor(Tenant $tenant): int
    {
        return $this->connection()->table($this->table())->where('tenant_id', $tenant->id)->delete();
    }

    public function revokeForUser(Tenant $tenant, string $userId): int
    {
        return $this->connection()->table($this->table())
            ->where('tenant_id', $tenant->id)->where('user_id', $userId)->delete();
    }

    /**
     * Forget session rows that predate tenant attribution, so the nullable
     * column does not accumulate unattributable rows forever.
     *
     * @return int the number of rows removed
     */
    public function pruneUnattributed(): int
    {
        return $this->connection()->table($this->table())->whereNull('tenant_id')->delete();
    }

    /**
     * The store this manager operates on is *always* the tenant session store.
     *
     * `session.table` / `session.connection` are deliberately request-mutable:
     * `ConfigureSessionContext` rewrites them per request so that the running
     * request reads and writes its own sessions. Resolving them here would make
     * a central administration action target `central_sessions` instead: the
     * `tenant_id` filter would match none of the tenant's rows (silently on
     * SQLite, where the tenant's sessions all survive; as a hard query error on
     * MySQL, which aborts the teardown), and pruning would target the central
     * operator sessions rather than the unattributed tenant ones. The tenant
     * store lives on the central connection regardless of who is asking, so it
     * is resolved from the immutable `session.tables` / `session.connections`
     * map instead.
     */
    private function connection(): \Illuminate\Database\Connection
    {
        return $this->db->connection((string) config('session.connections.tenant'));
    }

    private function table(): string
    {
        return (string) config('session.tables.tenant');
    }
}
