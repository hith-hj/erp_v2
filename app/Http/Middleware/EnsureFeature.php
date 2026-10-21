<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Plans\FeatureChecker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate a route on the features the tenant's *resolved* plan grants
 * (Spec §12, §15).
 *
 * Declared per route as `->middleware('feature:reporting.export')`, or with
 * several keys (`feature:api.access,reporting.export`) when the route needs all
 * of them. The check reads {@see FeatureChecker}, which folds the template, the
 * subscription's overrides and any live extension together, so a feature bought
 * as an extension opens the route without the tenant leaving its plan.
 *
 * Fail-closed by construction:
 *
 *  - an unidentified tenant (no tenant in context) is denied,
 *  - an unsubscribed tenant is denied,
 *  - a route that names no feature is a server-side misconfiguration and is
 *    refused loudly rather than silently opening to everyone.
 */
final class EnsureFeature
{
    public function __construct(private FeatureChecker $features) {}

    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        // The tenant is taken from the identifying middleware's request
        // attribute, falling back to the request-scoped context, so this works
        // whether or not the probe/route declared `tenant-identify` explicitly.
        $tenant = IdentifyTenant::tenantFrom($request);

        if ($features === []) {
            abort(500, 'The [feature] middleware requires at least one feature key.');
        }

        foreach ($features as $feature) {
            if (! $this->features->allows($tenant, $feature)) {
                abort(403, __('Your plan does not include [:feature].', ['feature' => $feature]));
            }
        }

        return $next($request);
    }
}
