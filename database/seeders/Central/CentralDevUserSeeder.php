<?php

declare(strict_types=1);

namespace Database\Seeders\Central;

use App\Models\Central\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

final class CentralDevUserSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Create a demo central admin user — dev only.
     *
     * Skipped in non-local/non-testing environments so production central
     * users are always created explicitly via the provisioning flow.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->info('CentralDevUserSeeder skipped (not a dev environment).');

            return;
        }

        User::firstOrCreate(
            ['email' => 'admin@admin.localhost'],
            [
                'name' => 'Central Admin',
                'password' => Hash::make('password'),
            ]
        );
    }
}
