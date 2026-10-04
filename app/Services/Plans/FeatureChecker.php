<?php

declare(strict_types=1);

namespace App\Services\Plans;

use App\Models\Central\Tenant;

/**
 * The single answer to "is this tenant entitled to that feature?".
 *
 * A feature is a named capability a plan grants — `reporting.export`,
 * `api.access` — and it is a different question from a limit: a limit caps how
 * much a tenant may do, a feature decides whether it may do it at all. Both are
 * resolved through {@see PlanResolver}, so a template declaration, a per-tenant
 * override and a live extension each count.
 *
 * Enforcement reads the *resolved* plan rather than `plans.features_json`
 * directly, because reading the template would silently ignore a tenant that
 * bought the feature as an extension or had it negotiated off.
 *
 * A thin seam over the resolver rather than a second implementation: the
 * layering lives in exactly one place, and this is where "gating" (route
 * middleware, Blade) meets "resolution".
 */
final class FeatureChecker
{
    public function __construct(private PlanResolver $resolver) {}

    /**
     * Whether the tenant is entitled to a feature.
     *
     * A null tenant — the central host, or a request before identification — is
     * denied rather than throwing. A gate that cannot identify the tenant must
     * fail closed, and the same call has to survive being made from a Blade
     * view rendered outside a tenant context.
     */
    public function allows(?Tenant $tenant, string $feature): bool
    {
        if ($tenant === null) {
            return false;
        }

        return $this->resolver->resolve($tenant)->grants($feature);
    }

    /**
     * Whether the tenant is entitled to *every* listed feature.
     *
     * Gating on several features is a conjunction: a route that needs both
     * `api.access` and `reporting.export` must not open for a tenant holding
     * only one of them.
     *
     * An empty list is denied rather than treated as vacuously satisfied — a
     * gate that states no requirement is a mistake, and a mistake must not read
     * as "everyone may enter".
     */
    public function allowsAll(?Tenant $tenant, string ...$features): bool
    {
        if ($features === []) {
            return false;
        }

        foreach ($features as $feature) {
            if (! $this->allows($tenant, $feature)) {
                return false;
            }
        }

        return true;
    }
}
