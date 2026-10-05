<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Models\Central\TenantDatabase;

/**
 * Fails closed when no operational database is actually open.
 *
 * `require-operational-database` and `open-operational-database` deliberately
 * *pass a request through* when a tenant has no operational database at all, so
 * that non-operational screens keep working. That means middleware alone cannot
 * guarantee the `operational` connection points somewhere real: an action that
 * queries `Material` without re-asserting it would read the `''` placeholder
 * connection instead of failing loudly.
 *
 * Every action on an operational model therefore calls {@see require()} first.
 * It is a service rather than a controller trait so console commands and future
 * entry points get the same guarantee.
 */
final class OperationalDatabaseGuard
{
    /**
     * The active operational database, or a fail-closed 409.
     */
    public function require(): TenantDatabase
    {
        $operationalDatabase = operationalDatabase();

        if (! $operationalDatabase instanceof TenantDatabase) {
            abort(409, 'No operational database is selected for this session.');
        }

        return $operationalDatabase;
    }
}
