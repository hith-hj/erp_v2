<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Models\Central\Tenant;

/**
 * Shared tenant selection for the `tenant:*` commands.
 *
 * This resolver was copy-pasted into every tenant command with slightly
 * different error handling; it is now defined once so all of them agree on
 * which tenants a `--tenant` filter resolves to.
 */
trait ResolvesTenants
{
    /**
     * The tenants a command should operate on: the single tenant named by
     * `--tenant`, or every tenant when the option is absent.
     *
     * Returns null after reporting an error when `--tenant` names a tenant
     * that does not exist.
     *
     * @return array<int, Tenant>|null
     */
    protected function resolveTenants(): ?array
    {
        $tenantId = $this->option('tenant');

        if (! is_string($tenantId) || $tenantId === '') {
            return Tenant::query()->orderBy('id')->get()->all();
        }

        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            $this->error('Tenant ['.$tenantId.'] does not exist.');

            return null;
        }

        return [$tenant];
    }
}
