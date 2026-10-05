<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\User as CentralUser;
use App\Services\Tenancy\TenantHandoff;

/**
 * Issue a central-to-tenant handoff for the operator who pressed the button.
 *
 * The central request never touches TenantContext — it only issues a
 * single-use, auditable token and hands the browser across, where the ordinary
 * tenant flow resolves the tenant again from the host.
 *
 * Refusals are domain failures rather than HTTP statuses, because the same
 * question ("may this tenant be entered?") is asked by the console too. The
 * controller decides that a refusal reads as a flash message.
 */
final class IssueTenantHandoff
{
    public function __construct(private TenantHandoff $handoff) {}

    /**
     * @return string the tenant-host URL to send the browser to
     *
     * @throws TenantException when the tenant may not be entered, or has no
     *                         registered domain to enter through
     */
    public function handle(Tenant $tenant, ?CentralUser $issuer = null): string
    {
        if (! $tenant->canAuthenticate()) {
            throw new TenantException('Only active tenants can be entered.');
        }

        return $this->handoff->issue($tenant, $issuer)['url'];
    }
}
