<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use Illuminate\Config\Repository as Config;
use Illuminate\Filesystem\FilesystemManager;

/**
 * Tenant/operational database scoped storage roots (Step 12.5 / Spec §36).
 *
 * The `local` (private) and `public` disks are re-rooted per tenancy scope:
 *
 *   tenant = null      → canonical roots (restored)
 *   tenant set         → storage/app/tenants/{tenantUlid}/{private,public}
 *   tenant + ds set    → …/tenants/{tenantUlid}/databases/{dsUlid}/{private,public}
 *
 * Every path segment comes from TenantContext / OperationalDatabaseContext ULIDs — never
 * from request input (Spec §27, §36).
 *
 * Restoration reads the canonical roots from config
 * (`filesystems.canonical_roots`) instead of snapshotting the current values,
 * so restoring never depends on what the previous request left behind
 * (Octane-safe).
 */
final class TenantAwareStorageManager
{
    /**
     * Disks rewritten per tenant scope, mapped to their sub-directory inside
     * the tenant root.
     *
     * @var array<string, string>
     */
    private const SCOPED_DISKS = [
        'local' => 'private',
        'public' => 'public',
    ];

    public function __construct(
        private Config $config,
        private FilesystemManager $filesystem,
        private TenantContext $tenantContext,
        private OperationalDatabaseContext $operationalDatabaseContext,
    ) {}

    /**
     * Re-root the scoped disks for the current tenancy scope.
     *
     * Idempotent: calling it again after the operational database changed appends
     * `databases/{dsUlid}/` to the roots (Steps 12.6, 12.7).
     */
    public function apply(): void
    {
        $tenant = $this->tenantContext->tenant();

        if ($tenant === null) {
            $this->clear();

            return;
        }

        $segments = [(string) $tenant->id];

        $operationalDatabase = $this->operationalDatabaseContext->operationalDatabase();

        if ($operationalDatabase !== null) {
            $segments[] = 'databases';
            $segments[] = (string) $operationalDatabase->id;
        }

        $root = tenants_storage_path(...$segments);

        foreach (self::SCOPED_DISKS as $disk => $directory) {
            $this->config->set(
                'filesystems.disks.'.$disk.'.root',
                $root.DIRECTORY_SEPARATOR.$directory,
            );
        }

        $this->filesystem->forgetDisk(array_keys(self::SCOPED_DISKS));
    }

    /**
     * Restore the canonical (non-tenant) roots — the central scope.
     */
    public function clear(): void
    {
        foreach (array_keys(self::SCOPED_DISKS) as $disk) {
            $canonical = $this->config->get('filesystems.canonical_roots.'.$disk);

            if ($canonical === null) {
                continue;
            }

            $this->config->set('filesystems.disks.'.$disk.'.root', $canonical);
        }

        $this->filesystem->forgetDisk(array_keys(self::SCOPED_DISKS));
    }

    /**
     * The root currently configured for a scoped disk.
     */
    public function root(string $disk = 'local'): ?string
    {
        $root = $this->config->get('filesystems.disks.'.$disk.'.root');

        return is_string($root) ? $root : null;
    }
}
