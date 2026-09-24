<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tenancy;

use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Minimal queueable job used by the tenancy test-suite.
 *
 * The job body is irrelevant: the assertions target the *payload* Laravel
 * stores for it, which is where TenantAwareQueue attaches the tenant identity.
 */
final class ProbeJob implements ShouldQueue
{
    public function handle(): void
    {
        // Intentionally empty.
    }
}
