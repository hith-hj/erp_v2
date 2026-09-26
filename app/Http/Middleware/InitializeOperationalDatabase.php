<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\TenantException;
use App\Models\Central\TenantDatabase;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\DataSourceContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Initialise the dynamic `operational` connection and publish the selected
 * data-source into DataSourceContext (Step 7.6).
 *
 * Must run *after* EnsureDataSourceAccess: ownership, status, plan and user
 * access have already been verified at this point.
 */
final class InitializeOperationalDatabase
{
    public function __construct(
        private TenantConnectionManager $connections,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $dataSource = $request->attributes->get(EnsureDataSourceAccess::DATA_SOURCE_ATTRIBUTE);

        if (! $dataSource instanceof TenantDatabase) {
            // The tenant has no operational data-source available. Requests
            // that only touch primary/central data (dashboard, database list,
            // profile) still work; the `operational` connection keeps its
            // placeholder configuration.
            return $next($request);
        }

        try {
            $this->connections->initialize($dataSource);
        } catch (TenantException) {
            abort(503, 'The selected data source is unavailable.');
        }

        app(DataSourceContext::class)->setDataSource($dataSource);

        return $next($request);
    }
}
