<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Models\Central\TenantDatabase;

/**
 * Fails closed when no operational database is actually open.
 *
 * Operational route middleware requires a validated database before continuing.
 * Actions also assert the context so callers outside those routes cannot query
 * the placeholder connection without a selected operational database.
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
            abort(409, __('No operational database is selected for this session.'));
        }

        return $operationalDatabase;
    }
}
