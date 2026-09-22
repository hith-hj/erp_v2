<?php

declare(strict_types=1);

namespace Database\Factories\Central;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Database\Eloquent\Factories\Factory;

final class TenantDatabaseFactory extends Factory
{
    protected $model = TenantDatabase::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => 'db-'.fake()->unique()->numberBetween(1, 1_000_000),
            'type' => DatabaseType::OPERATIONAL,
            'driver' => DatabaseDriver::SQLITE,
            'status' => DatabaseStatus::ACTIVE,
            'host' => null,
            'port' => null,
            'database' => null,
            'username' => null,
            'password' => null,
            'path' => null,
            'is_default' => false,
            'size_bytes' => 0,
        ];
    }
}
