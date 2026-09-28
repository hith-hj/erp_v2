<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\TenantException;
use App\Models\Central\TenantDatabase;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\OperationalDatabaseContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Initialise the dynamic `operational` connection and publish the selected
 * operational database into OperationalDatabaseContext (Step 7.6).
 *
 * Must run *after* RequireOperationalDatabase: ownership, status, plan and user
 * access have already been verified at this point.
 */
final class ConnectOperationalDatabase
{
    public function __construct(
        private TenantConnectionManager $connections,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $operationalDatabase = $request->attributes->get(RequireOperationalDatabase::OPERATIONAL_DATABASE_ATTRIBUTE);

        if (! $operationalDatabase instanceof TenantDatabase) {
            // The tenant has no operational database available. Requests
            // that only touch primary/central data (dashboard, database list,
            // profile) still work; the `operational` connection keeps its
            // placeholder configuration.
            return $next($request);
        }

        try {
            $this->connections->initialize($operationalDatabase);
        } catch (TenantException) {
            abort(503, 'The selected operational database is unavailable.');
        }

        app(OperationalDatabaseContext::class)->setOperationalDatabase($operationalDatabase);

        return $next($request);
    }
}
