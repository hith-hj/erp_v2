<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ResolvesTenants;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Console\Command;
use Throwable;

final class TenantSyncPermissionsCommand extends Command
{
    use ResolvesTenants;

    protected $signature = 'tenant:sync-permissions
        {--tenant= : Synchronize only this tenant ULID}
        {--dry-run : Report missing permissions and admin grants without changing data}';

    protected $description = 'Add registered permissions and default role grants to tenant primary databases';

    public function handle(TenantConnectionManager $connections): int
    {
        $tenants = $this->resolveTenants();
        if ($tenants === null) {
            return self::FAILURE;
        }

        foreach ($tenants as $tenant) {
            $primary = $tenant->primaryDatabase();
            if ($primary === null || $primary->status !== DatabaseStatus::ACTIVE) {
                $this->warn('Tenant ['.$tenant->id.']: no active primary database; skipped.');

                continue;
            }
            try {
                $connections->initialize($primary);
                $missing = array_diff(Permission::NAMES, Permission::query()->pluck('name')->all());
                $admin = Role::query()->where('name', 'admin')->first();
                $missingGrants = array_diff(RbacSeeder::GRANTS['admin'], $admin?->permissions()->pluck('name')->all() ?? []);
                $this->line('Tenant ['.$tenant->id.']: '.count($missing).' missing permissions; '.count($missingGrants).' missing admin grants.');
                if (! $this->option('dry-run')) {
                    // Memberships remain; the seeder replaces the old shared
                    // sales/purchases defaults with their kind-specific grants.
                    \Illuminate\Support\Facades\DB::connection('primary')->transaction(fn () => app(RbacSeeder::class)->run());
                    $this->info('Permissions synchronized.');
                }
            } catch (Throwable $exception) {
                report($exception);
                $this->error('Tenant ['.$tenant->id.']: permission synchronization failed.');

                return self::FAILURE;
            } finally {
                $connections->forget(DatabaseType::PRIMARY);
            }
        }

        return self::SUCCESS;
    }
}
