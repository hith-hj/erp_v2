<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * The default connection is `central` (see .env), so running
     * `php artisan db:seed` seeds the central registry. Tenant primary and
     * operational databases are seeded separately during provisioning
     * (Phase 9).
     */
    public function run(): void
    {
        $this->call([
            Central\SystemDefaultPlanSeeder::class,
            Central\CentralDevUserSeeder::class,
        ]);
    }
}
