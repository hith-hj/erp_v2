<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\TenantStatus;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;

/**
 * The operator's switch over a tenant: suspend it, or bring it back.
 *
 * Two boundaries are worth stating, because the subscription refactor made both
 * questions live at once:
 *
 *  - **Suspending is operational, not financial.** It closes the tenant's door
 *    (`Tenant::canAuthenticate()` stops being true, so every request from that
 *    host is refused) and changes nothing else. The subscription keeps running,
 *    the term keeps counting down, and the tenant keeps the plan it paid for —
 *    because `TenantStatus` answers "does this tenant work", and
 *    {@see \App\Enums\SubscriptionStatus} answers "what is it entitled to".
 *    Conflating them would mean a support suspension silently ending a paid
 *    term. To actually end one, cancel the subscription.
 *
 *  - **Suspending is a switch, not a teardown.** Sessions are deliberately left
 *    in place: a suspended tenant already cannot authenticate, and revoking
 *    them would turn a reversible switch into work to undo.
 *    {@see DeleteTenant} is the destructive counterpart and does revoke them.
 *
 * Legal moves live on {@see TenantStatus::transitionsFrom()}, so the lifecycle
 * has exactly one owner even after {@see \App\Services\Database\TenantProvisioner}
 * and {@see DeleteTenant} start writing the same column.
 */
final class ChangeTenantStatus
{
    /**
     * @throws TenantException when the move is not part of the lifecycle — a
     *                         deleted tenant cannot be reactivated, and a
     *                         suspended one is already suspended
     */
    public function handle(Tenant $tenant, TenantStatus $status): Tenant
    {
        $from = $tenant->status;

        if ($from === $status) {
            // Not an error: the tenant is already where the operator wants it,
            // and a double-click on "Suspend" should not read as a failure.
            return $tenant;
        }

        if (! $from->canTransitionTo($status)) {
            throw new TenantException(sprintf(
                'A tenant cannot go from [%s] to [%s]. Allowed from [%s]: %s.',
                $from->value,
                $status->value,
                $from->value,
                $this->allowedFrom($from),
            ));
        }

        $tenant->update(['status' => $status]);

        return $tenant->refresh();
    }

    private function allowedFrom(TenantStatus $from): string
    {
        $allowed = array_map(
            static fn (TenantStatus $status): string => $status->value,
            TenantStatus::transitionsFrom($from),
        );

        return $allowed === [] ? 'nothing — this status is final or pipeline-owned' : implode(', ', $allowed);
    }
}
