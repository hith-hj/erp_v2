<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Tenants\DeleteTenant;
use App\Actions\Tenants\ProvisionTenant;
use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseType;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Operational\Material;
use App\Services\Database\OperationalDatabaseManager;
use App\Services\Database\TenantConnectionManager;
use Database\Seeders\Central\SystemDefaultPlanSeeder;
use Illuminate\Database\Seeder;

final class VisualTestSeeder extends Seeder
{
    public const DOMAIN = 'test.localhost';

    public const ADMIN_EMAIL = 'admin@test.localhost';

    public const ADMIN_PASSWORD = 'password';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->info('VisualTestSeeder skipped (not a local/testing environment).');

            return;
        }

        $this->call(SystemDefaultPlanSeeder::class);

        $this->removeStaleVisualFixtures();

        $tenant = Tenant::query()
            ->whereHas('domains', fn($query) => $query->where('domain', self::DOMAIN))
            ->first();

        if ($tenant === null) {
            $plan = Plan::query()->systemDefault()->firstOrFail();

            $tenant = app(ProvisionTenant::class)->handle(new CreateTenantDTO(
                tenantName: 'Test Tenant',
                domain: self::DOMAIN,
                adminEmail: self::ADMIN_EMAIL,
                adminPassword: self::ADMIN_PASSWORD,
                planId: (string) $plan->id,
                primaryDriver: 'sqlite',
                operationalDriver: 'sqlite',
            ));
        }

        $operational = $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('is_default', true)
            ->firstOrFail();

        app(TenantConnectionManager::class)->initialize($operational);

        Material::query()->delete();
        Material::query()->create([
            'name' => 'Test Material',
            'description' => 'Material available for browser-based visual testing.',
            'created_by_user_id' => null,
        ]);

        $this->command?->info('Visual test tenant is ready at http://' . self::DOMAIN);
        $this->command?->info('Login: ' . self::ADMIN_EMAIL . ' / ' . self::ADMIN_PASSWORD);
    }

    private function removeStaleVisualFixtures(): void
    {
        $staleTenant = Tenant::query()
            ->whereHas('domains', fn($query) => $query->where('domain', 'visual-test.localhost'))
            ->first();

        if ($staleTenant !== null) {
            app(DeleteTenant::class)->handle($staleTenant);
        }
    }
}
