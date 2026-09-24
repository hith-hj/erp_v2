<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseDriver;
use App\Enums\TenantStatus;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\OperationalDatabaseManager;
use App\Services\Database\PrimaryDatabaseManager;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class CreateTenant
{
    public function __construct(
        private PrimaryDatabaseManager $primaryManager,
        private OperationalDatabaseManager $operationalManager,
    ) {}

    /**
     * Create a new tenant central record in the PROVISIONING state, with its
     * primary domain and (for sqlite) empty database files.
     */
    public function handle(CreateTenantDTO $dto): Tenant
    {
        if ($dto->isValid() === false) {
            throw new RuntimeException('Invalid tenant input: '.implode(', ', $dto->errors()));
        }

        $tenant = Tenant::create([
            'name' => $dto->tenantName,
            'status' => TenantStatus::PROVISIONING,
            'plan' => $dto->planId,
        ]);

        $tenant->domains()->create([
            'domain' => $dto->domain,
            'is_primary' => true,
        ]);

        // Eagerly create SQLite files so they exist even if provisioning
        // later fails — a missing file is easier to clean up than a ghost
        // TenantDatabase row pointing at a non-existent path.
        if (
            $dto->primaryDriver === DatabaseDriver::SQLITE->value ||
            $dto->operationalDriver === DatabaseDriver::SQLITE->value
        ) {
            $this->ensureTenantStorage($tenant->id, $tenant->name);
        }

        return $tenant;
    }

    private function ensureTenantStorage(string $tenantId, string $tenantName): void
    {
        $root = config('tenancy.storage_path', storage_path('app/tenants'));
        $directory = $root.DIRECTORY_SEPARATOR.$tenantName.$tenantId;

        if (! File::isDirectory($directory)) {
            File::ensureDirectoryExists($directory);
        }
    }
}
